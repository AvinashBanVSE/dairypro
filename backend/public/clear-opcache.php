<?php

declare(strict_types=1);
// Clear OPcache
if (function_exists('opcache_reset')) {
    opcache_reset();
    echo "✓ OPcache cleared successfully\n";
} else {
    echo "✗ OPcache is not enabled\n";
}

// Show phpinfo for OPcache
if (function_exists('opcache_get_status')) {
    $status = opcache_get_status();
    echo 'OPcache enabled: '.($status ? 'Yes' : 'No')."\n";
}
