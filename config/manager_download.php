<?php

return [
    // Only exact, independently verified Azure storage account hostnames.
    'azure_hosts' => array_merge([
        'oaidalleapiprodscus.blob.core.windows.net',
        'oaisdmntprnortheu.blob.core.windows.net',
        'oaisdmntprdenmarkeast.blob.core.windows.net',
    ], array_map(static fn ($host) => strtolower(trim($host)), explode(',', (string) env('MANAGER_DOWNLOAD_EXTRA_AZURE_HOSTS', '')))),
];
