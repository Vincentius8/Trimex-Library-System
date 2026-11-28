<?php

require_once dirname(__DIR__) . '/vendor/autoload.php';

if (php_sapi_name() === 'cli') {
    // Test query when run from command line
    $testQuery = "Recommend books about Philippine history";
    $result = (new Trimex\DeepSeekClient())->query($testQuery);
    
    echo "=== Test Query ===\n";
    echo "Input: $testQuery\n\n";
    echo "=== AI Response ===\n";
    echo ($result['success']) ? $result['response'] : "Error: " . $result['error'];
    echo "\n\n";
}
