<?php

namespace Tests\Feature;

use App\Services\ManagerCoverDownload;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ManagerDownloadHostTest extends TestCase
{
    public function test_known_hosts_and_configured_exact_host_are_allowed(): void
    {
        $service = new ManagerCoverDownload();
        foreach (['oaidalleapiprodscus.blob.core.windows.net', 'oaisdmntprnortheu.blob.core.windows.net', 'oaisdmntprdenmarkeast.blob.core.windows.net', 'files.oaiusercontent.com'] as $host) {
            $this->assertSame($host, $service->host('https://'.$host.'/file?sig=test'));
        }
        config(['manager_download.azure_hosts' => ['verifiedaccount.blob.core.windows.net']]);
        $this->assertSame('verifiedaccount.blob.core.windows.net', $service->host('https://verifiedaccount.blob.core.windows.net/file'));
    }

    public function test_untrusted_hosts_and_wildcards_are_rejected(): void
    {
        config(['manager_download.azure_hosts' => ['*.blob.core.windows.net', 'evil.example', 'verifiedaccount.blob.core.windows.net']]);
        foreach (['https://otheraccount.blob.core.windows.net/file', 'https://evil.example/file', 'https://verifiedaccount.blob.core.windows.net.evil.example/file', 'https://fakeoaiusercontent.com/file', 'http://verifiedaccount.blob.core.windows.net/file', 'https://verifiedaccount.blob.core.windows.net:444/file', 'https://user@verifiedaccount.blob.core.windows.net/file'] as $url) {
            try {
                (new ManagerCoverDownload())->host($url);
                $this->fail('Unexpectedly accepted '.$url);
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('image_file', $e->errors());
            }
        }
    }
}
