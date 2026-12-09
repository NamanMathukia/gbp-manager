<?php
// Print the framework error when a CLI resource or command cannot be found.

use CodeIgniter\CLI\CLI;

CLI::error('ERROR: ' . $code);
CLI::write($message);
CLI::newLine();
