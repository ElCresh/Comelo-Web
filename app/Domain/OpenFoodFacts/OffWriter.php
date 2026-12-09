<?php

namespace App\Domain\OpenFoodFacts;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Writes the reviewed fields of a product to Open Food Facts with its API v3
 * (PATCH /api/v3/product/{barcode}); a code it does not know is created.
 */
class OffWriter
{
    private const TIMEOUT_SECONDS = 30;

    private const MESSAGE_LENGTH = 500;

    /**
     * @param  array{name: string, lang: string, brand?: ?string, quantity?: ?string}  $values
     */
    public function write(string $barcode, array $values): OffWriteResult
    {
        /** @var array{user: ?string, password: ?string, url: string, basic_auth: ?string} $config */
        $config = config('comelo.off_write');
        $password = (string) ($config['password'] ?? '');

        try {
            $response = $this->request($config)->patch(
                rtrim($config['url'], '/').'/api/v3/product/'.$barcode,
                $this->body($config, $values),
            );
        } catch (ConnectionException) {
            return new OffWriteResult(WriteOutcome::Temporary, 'Open Food Facts could not be reached.');
        }

        return $this->result($response, $password);
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function request(array $config): PendingRequest
    {
        $request = Http::withUserAgent((string) config('comelo.off_user_agent'))
            ->asJson()
            ->acceptJson()
            // A followed redirect would turn the PATCH into a GET that reports success without writing.
            ->withoutRedirecting()
            ->timeout(self::TIMEOUT_SECONDS);

        if (is_string($config['basic_auth'] ?? null) && str_contains($config['basic_auth'], ':')) {
            [$user, $pass] = explode(':', $config['basic_auth'], 2);
            $request = $request->withBasicAuth($user, $pass);
        }

        return $request;
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function body(array $config, array $values): array
    {
        $lang = (string) $values['lang'];
        $product = [
            'lang' => $lang,
            'product_name_'.$lang => (string) $values['name'],
        ];

        $quantity = trim((string) ($values['quantity'] ?? ''));
        if ($quantity !== '') {
            $product['quantity'] = $quantity;
        }

        $brand = trim((string) ($values['brand'] ?? ''));
        if ($brand !== '') {
            $product['brands_tags_add'] = [$brand];
        }

        return [
            'user_id' => $config['user'],
            'password' => $config['password'],
            'comment' => 'Comelo '.config('comelo.version').', reviewed by the instance administrator',
            'lc' => $lang,
            'tags_lc' => $lang,
            'fields' => 'none',
            'product' => $product,
        ];
    }

    private function result(Response $response, string $password): OffWriteResult
    {
        $status = $response->status();

        if ($status === 429 || $status >= 500) {
            return new OffWriteResult(WriteOutcome::Temporary, $this->clean('Open Food Facts answered '.$status, $password));
        }

        $body = $response->json();
        $answer = is_array($body) && is_string($body['status'] ?? null) ? $body['status'] : null;
        $errors = is_array($body) ? $this->errors($body['errors'] ?? null) : null;

        if ($status === 200 && in_array($answer, ['success', 'success_with_warnings'], true)) {
            return new OffWriteResult(WriteOutcome::Saved);
        }

        if ($status === 200 && $answer === 'success_with_errors') {
            return new OffWriteResult(WriteOutcome::Saved, $this->clean($errors ?? 'Open Food Facts ignored some fields', $password));
        }

        return new OffWriteResult(
            WriteOutcome::Rejected,
            $this->clean($errors ?? 'Open Food Facts answered '.$status, $password),
        );
    }

    /**
     * The texts of an `errors` list as one line; null when there is none.
     */
    private function errors(mixed $errors): ?string
    {
        if (! is_array($errors)) {
            return null;
        }

        $texts = [];

        foreach ($errors as $error) {
            $message = is_array($error) ? ($error['message'] ?? null) : $error;
            $text = is_array($message) ? ($message['name'] ?? $message['id'] ?? null) : $message;
            $field = is_array($error) && is_array($error['field'] ?? null) ? ($error['field']['id'] ?? null) : null;

            if (is_string($text) && trim($text) !== '') {
                $texts[] = is_string($field) && $field !== '' ? $text.' ('.$field.')' : $text;
            }
        }

        return $texts === [] ? null : implode('; ', $texts);
    }

    private function clean(string $message, string $password): string
    {
        if ($password !== '') {
            $message = str_replace($password, '***', $message);
        }

        return mb_substr($message, 0, self::MESSAGE_LENGTH);
    }
}
