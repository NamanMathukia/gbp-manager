<?php

namespace App\Controllers\Api\V1;

use App\Controllers\BaseController;
use App\Models\ChangeHistoryModel;
use App\Services\LiveBusinessProfile;
use App\Services\MerchantCatalog;
use CodeIgniter\HTTP\ResponseInterface;
use RuntimeException;
use Throwable;

// Manages merchant consent and exposes only catalogs linked to the selected business group.
final class MerchantProducts extends BaseController
{
    private function catalog(): MerchantCatalog
    {
        return new MerchantCatalog(session()->get('app_user')['sub']);
    }

    private function business(int $id): ?array
    {
        return LiveBusinessProfile::ownedBusiness($id, session()->get('app_user')['sub']);
    }

    // Start OAuth from an authenticated, CSRF-protected request for an owned location.
    public function authorize(int $id): ResponseInterface
    {
        if (!$this->business($id)) return $this->result(404, 'Business location not found.');
        try {
            $client = $this->catalog()->authClient();
            $state = bin2hex(random_bytes(32));
            $verifier = bin2hex(random_bytes(32));
            $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
            $client->setState($state);
            $url = $client->createAuthUrl() . '&code_challenge=' . $challenge . '&code_challenge_method=S256';
            session()->set('merchant_oauth', [
                'state' => $state, 'verifier' => $verifier, 'id' => $id,
                'owner' => session()->get('app_user')['sub'], 'expires' => time() + 600,
            ]);
            return $this->result(200, 'Merchant authorization ready.', ['url' => $url]);
        } catch (Throwable $error) {
            return $this->failure($error);
        }
    }

    public function callback(): ResponseInterface
    {
        $pending = session()->get('merchant_oauth');
        $state = $this->request->getGet('state');
        $base = rtrim((string) env('app.frontendUrl', 'http://localhost:8100'), '/');
        if (!is_array($pending) || $pending['expires'] < time() || $pending['owner'] !== session()->get('app_user')['sub']
            || !is_string($state) || !hash_equals($pending['state'], $state)) {
            return redirect()->to($base . '/businesses');
        }
        // Consume the verified state before exchanging the code or recording a decline.
        session()->remove('merchant_oauth');
        $page = $base . '/businesses/' . $pending['id'] . '/products';
        if (!$this->business($pending['id'])) return redirect()->to($base . '/businesses');
        $catalog = $this->catalog();
        try {
            $code = $this->request->getGet('code');
            if ($this->request->getGet('error') === 'access_denied') {
                $catalog->mark('declined');
            } elseif (is_string($code) && $code !== '') {
                $catalog->complete($code, $pending['verifier']);
            } else {
                $catalog->mark('failed');
            }
        } catch (Throwable $error) {
            $catalog->mark($error->getCode() === 403 ? 'declined' : 'failed');
        }
        return redirect()->to($page);
    }

    // An initial page load returns consent and linked accounts. Selecting a catalog returns one product page.
    public function index(int $id): ResponseInterface
    {
        $business = $this->business($id);
        if (!$business) return $this->result(404, 'Business location not found.');
        try {
            $catalog = $this->catalog();
            $status = $catalog->connection()['status'] ?? 'needed';
            if ($status !== 'connected') return $this->result(200, 'Merchant connection status.', ['status' => $status]);

            $account = $this->request->getGet('account');
            if ($account === null) {
                $accounts = [];
                foreach ($catalog->pages('accounts/v1/accounts', 'accounts') as $candidate) {
                    $name = $candidate['name'] ?? '';
                    if (preg_match('#^accounts/\d+$#D', $name) && $catalog->isLinked($name, $business)) {
                        $accounts[] = ['name' => $name, 'label' => $candidate['accountName'] ?? $name];
                    }
                }
                return $this->result(200, 'Linked Merchant accounts.', ['status' => $status, 'accounts' => $accounts]);
            }

            $this->assertLinked($catalog, $account, $business);
            $page = $this->request->getGet('page_token') ?? '';
            if (!is_string($page) || strlen($page) > 2048) throw new RuntimeException('Invalid product page.', 422);
            $products = $catalog->request('products/v1/' . $account . '/products', ['pageSize' => 50] + ($page ? ['pageToken' => $page] : []));
            $sources = [];
            // Products can be read across sources. Google accepts these writes only through primary API sources.
            foreach ($catalog->pages('datasources/v1/' . $account . '/dataSources', 'dataSources') as $source) {
                if (($source['input'] ?? '') === 'API' && isset($source['primaryProductDataSource'])) {
                    $sources[] = ['name' => $source['name'], 'label' => $source['displayName'] ?? $source['name']];
                }
            }
            return $this->result(200, 'Products retrieved.', ['status' => $status, 'sources' => $sources] + $products);
        } catch (Throwable $error) {
            if ($error->getCode() === 409 && ($this->catalog()->connection()['status'] ?? '') === 'expired') {
                return $this->result(200, 'Merchant connection expired.', ['status' => 'expired']);
            }
            return $this->failure($error);
        }
    }

    // Revalidate the workspace, account link, data source and submitted fields on every write.
    public function save(int $id): ResponseInterface
    {
        $business = $this->business($id);
        if (!$business) return $this->result(404, 'Business location not found.');
        try {
            $catalog = $this->catalog();
            $input = $this->request->getJSON(true);
            if (!is_array($input)) throw new RuntimeException('Enter valid product details.', 422);
            $account = $input['account'] ?? '';
            $this->assertLinked($catalog, $account, $business);
            $source = $input['dataSource'] ?? '';
            if (!is_string($source) || !preg_match('#^' . preg_quote($account, '#') . '/dataSources/\d+$#D', $source)) {
                throw new RuntimeException('Choose a Merchant Center data source.', 422);
            }
            $details = $catalog->request('datasources/v1/' . $source);
            if (($details['input'] ?? '') !== 'API' || !isset($details['primaryProductDataSource'])) {
                throw new RuntimeException('Choose a primary API data source.', 422);
            }
            $offer = $this->field($input, 'offerId', 50);
            $language = $this->field($input, 'contentLanguage', 2);
            $label = $this->field($input, 'feedLabel', 20);
            $currency = $this->field($input, 'currency', 3);
            $price = $this->field($input, 'price', 16);
            $availability = $this->field($input, 'availability', 15);
            if (!preg_match('/^[a-z]{2}$/D', $language) || !preg_match('/^[A-Z0-9_-]{1,20}$/D', $label)
                || !preg_match('/^[A-Z]{3}$/D', $currency) || !preg_match('/^\d{1,9}(?:\.\d{1,6})?$/D', $price)
                || !in_array($availability, ['IN_STOCK', 'OUT_OF_STOCK', 'PREORDER', 'BACKORDER'], true)) {
                throw new RuntimeException('Check language, feed label, price, currency and availability.', 422);
            }
            // Merchant API uses integer micros. Convert the decimal string without floating-point rounding.
            [$units, $fraction] = array_pad(explode('.', $price, 2), 2, '');
            $attributes = [
                'title' => $this->field($input, 'title', 150),
                'description' => $this->field($input, 'description', 5000),
                'link' => $this->httpsUrl($input, 'link'),
                'imageLink' => $this->httpsUrl($input, 'imageLink'),
                'productTypes' => [$this->field($input, 'category', 750)],
                'price' => ['amountMicros' => (string) ((int) $units * 1000000 + (int) str_pad($fraction, 6, '0')), 'currencyCode' => $currency],
                'availability' => $availability,
            ];
            $body = ['offerId' => $offer, 'contentLanguage' => $language, 'feedLabel' => $label, 'productAttributes' => $attributes];
            // Use Google's URL-safe resource identifier because a SKU can contain path characters.
            $encoded = rtrim(strtr(base64_encode($language . '~' . $label . '~' . $offer), '+/', '-_'), '=');
            $prefix = 'products/v1/' . $account;
            $editing = strtoupper($this->request->getMethod()) === 'PUT';
            $previous = null;
            if ($editing) {
                $previous = $catalog->request($prefix . '/products/' . $encoded);
                if (($previous['dataSource'] ?? '') !== $source) throw new RuntimeException('Choose the product’s original API data source.', 422);
                $attributes['productTypes'] = array_merge($attributes['productTypes'],
                    array_slice($previous['productAttributes']['productTypes'] ?? [], 1));
                $body['productAttributes'] = $attributes;
                // PATCH only the fields in this editor so other catalog attributes survive the update.
                $mask = implode(',', array_map(static fn ($key) => 'productAttributes.' . $key, array_keys($attributes)));
                $saved = $catalog->request($prefix . '/productInputs/' . $encoded, ['dataSource' => $source, 'updateMask' => $mask], 'PATCH', $body);
            } else {
                try {
                    $catalog->request($prefix . '/products/' . $encoded);
                    throw new RuntimeException('This product ID already exists. Edit it from the catalog.', 409);
                } catch (RuntimeException $error) {
                    if ($error->getCode() !== 404) throw $error;
                }
                $saved = $catalog->request($prefix . '/productInputs:insert', ['dataSource' => $source], 'POST', $body);
            }
            // The Google write already succeeded. Audit errors must not make the browser retry it.
            try {
                model(ChangeHistoryModel::class)->record([
                    'business_id' => $id, 'google_account_id' => $business['google_account_id'],
                    'action_type' => $editing ? 'product_updated' : 'product_added', 'entity_type' => 'product',
                    'entity_id' => $offer, 'field_name' => 'title', 'old_value' => $previous['productAttributes']['title'] ?? null,
                    'new_value' => $attributes['title'], 'status' => 'success',
                ]);
            } catch (Throwable) {
                log_message('error', 'Could not record Merchant product activity for location {id}.', ['id' => $id]);
            }
            return $this->result($editing ? 200 : 201, 'Product submitted to Merchant Center. Google may take time to process it.', $saved);
        } catch (Throwable $error) {
            return $this->failure($error);
        }
    }

    private function assertLinked(MerchantCatalog $catalog, mixed $account, array $business): void
    {
        if (!is_string($account) || !preg_match('#^accounts/\d+$#D', $account) || !$catalog->isLinked($account, $business)) {
            throw new RuntimeException('Select a Merchant Center account linked to this business group.', 403);
        }
    }

    private function field(array $input, string $key, int $limit): string
    {
        $value = $input[$key] ?? null;
        if (!is_string($value) || trim($value) === '' || mb_strlen($value) > $limit) {
            throw new RuntimeException('Enter a valid value for ' . $key . '.', 422);
        }
        return trim($value);
    }

    // Product and image URLs are submitted to Google as references. This backend does not fetch them.
    private function httpsUrl(array $input, string $key): string
    {
        $value = $this->field($input, $key, 2000);
        if (!filter_var($value, FILTER_VALIDATE_URL) || parse_url($value, PHP_URL_SCHEME) !== 'https'
            || parse_url($value, PHP_URL_USER) !== null) {
            throw new RuntimeException('Enter a public HTTPS product or image URL.', 422);
        }
        return $value;
    }

    // Expose actionable messages while keeping raw upstream responses and credentials out of the browser.
    private function failure(Throwable $error): ResponseInterface
    {
        $status = $error->getCode();
        if ($error instanceof RuntimeException && in_array($status, [400, 401, 403, 404, 409, 422, 429, 502, 503], true)) {
            return $this->result($status === 401 ? 502 : $status, $error->getMessage());
        }
        log_message('error', 'Merchant request failed ({type}).', ['type' => $error::class]);
        return $this->result(502, 'Merchant Center could not complete the request.');
    }

    private function result(int $status, string $message, ?array $data = null): ResponseInterface
    {
        return $this->response->setHeader('Cache-Control', 'no-store')->setStatusCode($status)
            ->setJSON(['success' => $status < 400, 'message' => $message, 'data' => $data]);
    }
}
