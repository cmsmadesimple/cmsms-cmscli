<?php
#--------------------------------------------------
# See LICENSE for full license information.
#--------------------------------------------------
/**
 * Property-Based Test: ConfigSet regex replacement
 *
 * Property 1: Config-set round trip preserves value
 * For any valid variable name and string value, the regex replacement produces
 * a config.php where the variable equals the new value and other variables
 * remain unchanged.
 *
 * **Validates: Requirements 16.1**
 *
 * Feature: cmscli-v2-upgrade, Property 1: Config-set round trip preserves value
 *
 * Run: php tests/ConfigSetPropertyTest.php
 * Exit code 0 = all passed, 1 = failure
 */

// Load composer autoloader for getopt-php dependency, then the project classes
require_once __DIR__ . '/../vendor/autoload.php';

// The ConfigSet class extends Command which extends GetOpt\Command.
// Since we only need the static applyReplacement method, we load the
// class hierarchy manually to avoid needing the full App/CMSMS context.
require_once __DIR__ . '/../src/GetOptExt/Option.php';
require_once __DIR__ . '/../src/GetOptExt/Command.php';
require_once __DIR__ . '/../src/Commands/ConfigSet.php';

use CMSMS\CLI\Commands\ConfigSet;

// ---- Test Infrastructure ----

$totalTests = 0;
$passedTests = 0;
$failures = [];

function assertEqual($expected, $actual, $message) {
    global $totalTests, $passedTests, $failures;
    $totalTests++;
    if ($expected === $actual) {
        $passedTests++;
        return true;
    }
    $failures[] = "$message\n  Expected: " . var_export($expected, true) . "\n  Actual:   " . var_export($actual, true);
    return false;
}

function assertTrue($condition, $message) {
    global $totalTests, $passedTests, $failures;
    $totalTests++;
    if ($condition) {
        $passedTests++;
        return true;
    }
    $failures[] = "$message (expected true, got false)";
    return false;
}

function assertNotNull($value, $message) {
    global $totalTests, $passedTests, $failures;
    $totalTests++;
    if ($value !== null) {
        $passedTests++;
        return true;
    }
    $failures[] = "$message (expected non-null, got null)";
    return false;
}

/**
 * Build a config.php template with given variables and values.
 */
function makeConfigPhp(array $vars): string {
    $lines = ["<?php"];
    foreach ($vars as $name => $value) {
        $exported = var_export($value, true);
        $lines[] = "\$config['$name'] = $exported;";
    }
    return implode("\n", $lines) . "\n";
}

/**
 * Parse a config.php string and return the $config array.
 * Uses eval in a controlled context (test-only, generated content).
 */
function parseConfigPhp(string $content): ?array {
    $config = [];
    // Strip the opening PHP tag so we can eval the rest
    $code = preg_replace('/^<\?php\s*/', '', $content);
    // Suppress any warnings during eval
    $result = @eval($code);
    if ($result === false && error_get_last()) {
        return null; // Parse error
    }
    return $config;
}

// ---- Test Data Generators ----

/**
 * Variable names typical of CMSMS config.php
 */
function variableNames(): array {
    return [
        'db_hostname',
        'db_username',
        'db_password',
        'db_name',
        'db_prefix',
        'root_url',
        'root_path',
        'admin_dir',
        'uploads_path',
        'image_uploads_url',
        'ssl_url',
        'query_var',
        'timezone',
        'locale',
        'debug',
    ];
}

/**
 * Test values including edge cases with special characters.
 */
function testValues(): array {
    return [
        // Simple string values
        'localhost',
        '/var/www/html/cmsms',
        'http://example.com',
        'https://example.com/subdir',
        'cmsuser',
        'cms_',

        // Numeric string values
        '0',
        '42',
        '3306',
        '100',

        // Empty string
        '',

        // Values with special characters
        "it's a test",               // single quote
        'path\\to\\dir',             // backslashes
        'value with "quotes"',       // double quotes
        'dollar$sign',               // dollar sign
        'back`tick',                 // backtick
        'line1\nline2',              // literal \n (not newline)
        'special!@#%^&*()',          // various special chars
        'C:\\Users\\admin\\site',    // Windows-style path
        'password_with_$pecial!',    // mixed special in password
        'utf8: hello',              // basic ASCII (safe subset)

        // Longer values
        'https://www.example.com/very/long/path/to/some/resource/in/the/site',
        '/home/user/public_html/modules/../uploads',
    ];
}

// ---- Property Tests ----

echo "Property Test: ConfigSet regex replacement\n";
echo "Feature: cmscli-v2-upgrade, Property 1: Config-set round trip preserves value\n";
echo "Validates: Requirements 16.1\n";
echo str_repeat("=", 70) . "\n\n";

// Define a base config with multiple variables to test preservation of others
$baseVars = [
    'db_hostname' => 'localhost',
    'db_username' => 'cmsuser',
    'db_password' => 'secret123',
    'db_name' => 'cms_db',
    'db_prefix' => 'cms_',
    'root_url' => 'http://example.com',
    'root_path' => '/var/www/html',
    'admin_dir' => 'admin',
];

$varNames = variableNames();
$values = testValues();
$iterations = 0;

echo "Testing property: for any valid variable name and string value,\n";
echo "the regex replacement updates the target and preserves other variables.\n\n";

// Test 1: For each variable in the base config, test with each value
echo "--- Round-trip for variables in multi-variable config ---\n";
foreach (array_keys($baseVars) as $targetVar) {
    foreach ($values as $newValue) {
        $iterations++;
        $configContent = makeConfigPhp($baseVars);

        // Apply the replacement
        $result = ConfigSet::applyReplacement($configContent, $targetVar, $newValue);

        // The result must not be null (variable exists)
        if (!assertNotNull($result, "applyReplacement returned null for var='$targetVar', value=" . var_export($newValue, true))) {
            continue;
        }

        // The result must be parseable PHP
        $parsed = parseConfigPhp($result);
        if (!assertTrue($parsed !== null, "Result is not valid PHP for var='$targetVar', value=" . var_export($newValue, true))) {
            continue;
        }

        // The target variable must equal the new value
        assertEqual($newValue, $parsed[$targetVar] ?? '__MISSING__',
            "Target var '$targetVar' should be " . var_export($newValue, true));

        // All other variables must remain unchanged
        foreach ($baseVars as $otherVar => $originalValue) {
            if ($otherVar === $targetVar) continue;
            assertEqual($originalValue, $parsed[$otherVar] ?? '__MISSING__',
                "Other var '$otherVar' should be unchanged when setting '$targetVar'");
        }
    }
}

// Test 2: Variables with underscores and various naming patterns
echo "\n--- Variable names with underscores ---\n";
$underscoreVars = [
    'db_hostname' => 'original_host',
    'image_uploads_url' => '/uploads/images',
    'ssl_url' => 'https://secure.example.com',
    'query_var' => 'page',
];

foreach (array_keys($underscoreVars) as $targetVar) {
    foreach (array_slice($values, 0, 10) as $newValue) {
        $iterations++;
        $configContent = makeConfigPhp($underscoreVars);
        $result = ConfigSet::applyReplacement($configContent, $targetVar, $newValue);

        if (!assertNotNull($result, "applyReplacement returned null for underscore var='$targetVar'")) {
            continue;
        }

        $parsed = parseConfigPhp($result);
        if (!assertTrue($parsed !== null, "Result is not valid PHP for underscore var='$targetVar'")) {
            continue;
        }

        assertEqual($newValue, $parsed[$targetVar] ?? '__MISSING__',
            "Underscore var '$targetVar' should be " . var_export($newValue, true));

        foreach ($underscoreVars as $otherVar => $originalValue) {
            if ($otherVar === $targetVar) continue;
            assertEqual($originalValue, $parsed[$otherVar] ?? '__MISSING__',
                "Other var '$otherVar' unchanged when setting underscore var '$targetVar'");
        }
    }
}

// Test 3: Config with different quote styles and spacing
echo "\n--- Config with varied formatting ---\n";
$variedFormats = [
    "\$config['db_hostname'] = 'localhost';\n",
    "\$config[\"db_username\"] = 'admin';\n",
    "\$config['db_password'] = 'pass123';\n",
    "\$config[ 'root_url' ] = 'http://example.com';\n",
];

$variedContent = "<?php\n" . implode('', $variedFormats);

$formatTests = [
    'db_hostname' => ['localhost', 'newhost.example.com'],
    'db_username' => ['admin', 'newuser'],
    'db_password' => ['pass123', 'new$ecret!'],
    'root_url' => ['http://example.com', 'https://new.example.com/site'],
];

foreach ($formatTests as $targetVar => $pair) {
    $iterations++;
    list($originalVal, $newValue) = $pair;
    $result = ConfigSet::applyReplacement($variedContent, $targetVar, $newValue);

    if (!assertNotNull($result, "applyReplacement returned null for varied format var='$targetVar'")) {
        continue;
    }

    $parsed = parseConfigPhp($result);
    if (!assertTrue($parsed !== null, "Result is not valid PHP for varied format var='$targetVar'")) {
        continue;
    }

    assertEqual($newValue, $parsed[$targetVar] ?? '__MISSING__',
        "Varied format var '$targetVar' should be " . var_export($newValue, true));
}

// Test 4: Variable not in config returns null
echo "\n--- Non-existent variable returns null ---\n";
$iterations++;
$configContent = makeConfigPhp($baseVars);
$result = ConfigSet::applyReplacement($configContent, 'nonexistent_var', 'somevalue');
assertEqual(null, $result, "Non-existent variable should return null");

// ---- Results ----

echo "\n" . str_repeat("=", 70) . "\n";
echo "Property Test Results\n";
echo str_repeat("=", 70) . "\n";
echo "Iterations: $iterations\n";
echo "Assertions: $totalTests\n";
echo "Passed: $passedTests\n";
echo "Failed: " . count($failures) . "\n";

if (!empty($failures)) {
    echo "\nFAILURES:\n";
    foreach ($failures as $i => $failure) {
        echo "  " . ($i + 1) . ") $failure\n";
    }
    echo "\nRESULT: FAILED\n";
    exit(1);
}

echo "\nRESULT: PASSED\n";
echo "Property 1 (Config-set round trip preserves value) holds for all $iterations test cases.\n";
exit(0);
