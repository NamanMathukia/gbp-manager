<?php

// Owns the local PHP server, media-only listener, tunnel, and optional job processes for one terminal session.

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use RuntimeException;
use Throwable;

final class RunLocalBackend extends BaseCommand
{
    protected $group = 'GBP';
    protected $name = 'gbp:run';
    protected $description = 'Run the local API and its media-only Cloudflare Quick Tunnel.';
    protected $usage = 'gbp:run [--port 8090] [--cloudflared /path/to/cloudflared] [--jobs | --no-jobs]';
    protected $options = [
        '--port' => 'Local API port (default 8090).',
        '--cloudflared' => 'Path to the cloudflared executable when it is outside PATH.',
        '--jobs' => 'Also run enabled profile synchronization every minute.',
        '--no-jobs' => 'Skip background jobs when using a separate scheduler.',
    ];

    private array $processes = [];
    private array $logs = [];
    private bool $stopping = false;

    public function run(array $params): int
    {
        register_shutdown_function($this->stop(...));
        if (function_exists('sapi_windows_set_ctrl_handler')) {
            sapi_windows_set_ctrl_handler(function (): void {
                $this->stopping = true;
            });
        } elseif (function_exists('pcntl_async_signals')) {
            pcntl_async_signals(true);
            foreach ([SIGINT, SIGTERM] as $signal) {
                pcntl_signal($signal, function (): void {
                    $this->stopping = true;
                });
            }
        }

        try {
            $apiPort = filter_var(CLI::getOption('port') ?? '8090', FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1, 'max_range' => 65535]]);
            if (!$apiPort) {
                throw new RuntimeException('Choose a valid API port.');
            }
            if ($this->connects($apiPort, '127.0.0.1') || $this->connects($apiPort, '[::1]')) {
                throw new RuntimeException("Port {$apiPort} is already in use. Stop the existing PHP server first.");
            }
            // Tunnel traffic lands on a narrow listener that cannot reach the workspace API routes.
            $mediaPort = $this->freePort();
            $this->start('media', [PHP_BINARY, '-S', "127.0.0.1:{$mediaPort}", '-t', ROOTPATH . 'dev',
                ROOTPATH . 'dev/post-media-router.php'], $this->logPath('media'));
            $this->awaitPort('media', $mediaPort);

            $tunnelLog = $this->logPath('tunnel');
            CLI::write('Starting the media tunnel...');
            $this->start('tunnel', [$this->cloudflared(), 'tunnel', '--url', "http://127.0.0.1:{$mediaPort}"], $tunnelLog);
            $url = $this->awaitTunnel($tunnelLog);
            // Pass the temporary hostname to the API and workers without writing it into .env.
            $env = array_replace(getenv(), ['GBP_POST_MEDIA_BASE_URL' => $url . '/api/v1/post-media']);

            $this->start('api', [PHP_BINARY, '-d', 'upload_max_filesize=30M', '-d', 'post_max_size=32M',
                '-S', "127.0.0.1:{$apiPort}", '-t', FCPATH, SYSTEMPATH . 'rewrite.php'], $this->logPath('api'), $env);
            $this->awaitPort('api', $apiPort);
            CLI::write("Backend ready at http://localhost:{$apiPort}", 'green');
            CLI::write("Media tunnel ready at {$url}");
            CLI::write('Press Ctrl+C to stop.');
            $jobs = CLI::getOption('no-jobs') === null ? ['gbp:publish-posts'] : [];
            if ($jobs && CLI::getOption('jobs') !== null) {
                $jobs[] = 'gbp:sync';
            }
            if ($jobs) {
                CLI::write('Scheduled posts will be checked every minute.');
            }
            $this->monitor($env, $jobs);
            return EXIT_SUCCESS;
        } catch (Throwable $error) {
            if (!$this->stopping) {
                CLI::error($error->getMessage());
                return EXIT_ERROR;
            }
            return EXIT_SUCCESS;
        } finally {
            $this->stop();
        }
    }

    private function freePort(): int
    {
        $socket = @stream_socket_server('tcp://127.0.0.1:0');
        if (!$socket) {
            throw new RuntimeException('Could not reserve a local media port.');
        }
        $address = stream_socket_get_name($socket, false);
        fclose($socket);
        return (int) substr(strrchr($address, ':'), 1);
    }

    private function cloudflared(): string
    {
        $configured = CLI::getOption('cloudflared');
        if ($configured !== null) {
            if (!is_string($configured) || !is_file($configured)) {
                throw new RuntimeException('--cloudflared must point to the installed executable.');
            }
            return realpath($configured);
        }
        if (PHP_OS_FAMILY === 'Windows') {
            $local = getenv('LOCALAPPDATA');
            $winget = $local . '/Microsoft/WinGet';
            $candidates = [
                $winget . '/Links/cloudflared.exe',
                ...(glob($winget . '/Packages/Cloudflare.cloudflared_*/cloudflared.exe') ?: []),
            ];
            foreach (['ProgramFiles', 'ProgramFiles(x86)', 'ProgramW6432'] as $variable) {
                $directory = getenv($variable);
                if ($directory) {
                    $candidates[] = $directory . '/cloudflared/cloudflared.exe';
                    $candidates[] = $directory . '/WinGet/Links/cloudflared.exe';
                }
            }
            foreach ($candidates as $candidate) {
                if (is_file($candidate)) {
                    return $candidate;
                }
            }
        }
        return PHP_OS_FAMILY === 'Windows' ? 'cloudflared.exe' : 'cloudflared';
    }

    private function logPath(string $name): string
    {
        $path = tempnam(WRITEPATH . 'logs', 'gbp-run-' . $name . '-');
        if ($path === false) {
            throw new RuntimeException('Could not open a local runner log.');
        }
        $this->logs[] = $path;
        return $path;
    }

    private function start(string $name, array $command, ?string $log, ?array $env = null): void
    {
        $output = $log === null ? STDOUT : ['file', $log, 'a'];
        $process = @proc_open($command, [STDIN, $output, $log === null ? STDERR : $output], $pipes, ROOTPATH, $env,
            ['bypass_shell' => true, 'create_process_group' => true]);
        if (!is_resource($process)) {
            throw new RuntimeException("Could not start {$name}. For the tunnel, install cloudflared or pass --cloudflared.");
        }
        $this->processes[$name] = $process;
    }

    private function connects(int $port, string $host): bool
    {
        $socket = @stream_socket_client("tcp://{$host}:{$port}", timeout: 0.25);
        if (!$socket) {
            return false;
        }
        fclose($socket);
        return true;
    }

    private function awaitPort(string $name, int $port): void
    {
        $deadline = microtime(true) + 5;
        do {
            $this->requireRunning($name);
            if ($this->connects($port, '127.0.0.1')) {
                return;
            }
            usleep(100_000);
        } while (!$this->stopping && microtime(true) < $deadline);
        throw new RuntimeException("The {$name} listener did not start on port {$port}.");
    }

    private function awaitTunnel(string $file): string
    {
        $deadline = microtime(true) + 45;
        do {
            $this->requireRunning('tunnel');
            $output = file_get_contents($file);
            if (preg_match('#https://[a-z0-9-]+\.trycloudflare\.com\b#', $output, $matches)
                && str_contains($output, 'Registered tunnel connection')) {
                return $matches[0];
            }
            usleep(250_000);
        } while (!$this->stopping && microtime(true) < $deadline);
        throw new RuntimeException('Cloudflare did not establish a Quick Tunnel. Check that cloudflared can connect and that no local tunnel config disables Quick Tunnels.');
    }

    private function requireRunning(string $name): void
    {
        if (!proc_get_status($this->processes[$name])['running']) {
            $hint = $name === 'tunnel' ? ' Check your Cloudflare connection or pass the installed executable with --cloudflared.' : '';
            throw new RuntimeException("The {$name} process exited unexpectedly.{$hint}");
        }
    }

    private function monitor(array $env, array $jobs): void
    {
        $nextJobAt = [];
        while (!$this->stopping) {
            foreach (['tunnel', 'media', 'api'] as $name) {
                $this->requireRunning($name);
            }
            // One process per job avoids overlapping cycles in the same runner.
            foreach ($jobs as $job) {
                if (isset($this->processes[$job]) && !proc_get_status($this->processes[$job])['running']) {
                    proc_close($this->processes[$job]);
                    unset($this->processes[$job]);
                }
                if (!isset($this->processes[$job]) && time() >= ($nextJobAt[$job] ?? 0)) {
                    $this->start($job, [PHP_BINARY, ROOTPATH . 'spark', $job], null, $env);
                    $nextJobAt[$job] = time() + 60;
                }
            }
            usleep(250_000);
        }
    }

    private function stop(): void
    {
        foreach (array_reverse($this->processes) as $process) {
            if (proc_get_status($process)['running']) {
                proc_terminate($process);
            }
            proc_close($process);
        }
        $this->processes = [];
        foreach ($this->logs as $log) {
            @unlink($log);
        }
        $this->logs = [];
    }
}
