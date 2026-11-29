<?php
namespace App\Services;

use Illuminate\Validation\ValidationException;

class ManagerCoverDownload
{
    public const MAX_BYTES = 5 * 1024 * 1024;

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['image_file' => $message]);
    }

    public function host(string $url): string
    {
        $parts = parse_url($url);
        $host = strtolower($parts['host'] ?? '');
        if (!$parts || ($parts['scheme'] ?? '') !== 'https' || isset($parts['user'], $parts['pass']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment']) || ($parts['port'] ?? 443) !== 443 || preg_match('/[\\x00-\\x20\\x7f\\\\\\\\]/', $url) || !preg_match('/^[a-z0-9.-]+$/D', $host)) {
            $this->fail('Invalid HTTPS download URL.');
        }
        $allowed = false;
        foreach (['oaiusercontent.com', 'blob.core.windows.net'] as $suffix) {
            // Azure is restricted to the known OpenAI file storage account prefix.
            if ($suffix === 'blob.core.windows.net') {
                $allowed = $allowed || in_array($host, [
                    'oaidalleapiprodscus.blob.core.windows.net',
                    'oaisdmntprnortheu.blob.core.windows.net',
                ], true);
            } else {
                $allowed = $allowed || $host === $suffix || str_ends_with($host, '.'.$suffix);
            }
        }
        if (!$allowed) $this->fail('Unsupported file host: '.substr($host, 0, 253).'.');
        return $host;
    }

    public function fetch(string $url): string
    {
        $host = $this->host($url);
        $ips = @gethostbynamel($host) ?: [];
        if (!$ips) $this->fail('File host resolution failed.');
        foreach ($ips as $ip) {
            if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE)) $this->fail('Unsafe file host address.');
        }
        if (!function_exists('curl_init')) $this->fail('File transport unavailable.');
        $body = '';
        $ch = curl_init($url);
        try {
            curl_setopt_array($ch, [
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_PROXY => '',
                CURLOPT_RESOLVE => [$host.':443:'.$ips[0]],
                CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_TIMEOUT => 15,
                CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body): int {
                    if (strlen($body) + strlen($chunk) > self::MAX_BYTES) return 0;
                    $body .= $chunk;
                    return strlen($chunk);
                },
            ]);
            $ok = curl_exec($ch);
            $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            if ($ok === false || $status !== 200 || $body === '') $this->fail('File download failed, expired or exceeds 5 MiB.');
        } finally {
            curl_close($ch);
        }
        return $body;
    }
}
