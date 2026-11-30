<?php
// Standalone test: php tests/PaymentNeedsWebhookTest.php
// A payment starts only when the module holds its webhook (id and secret): without it the shop is never told that
// the invoice was paid. The check reads the stored setting only, no API call. A shop connected by an earlier
// version keeps working. Runs the real module class against stand-ins for the PrestaShop classes it touches.
if (PHP_SAPI !== 'cli') { exit; }
error_reporting(E_ALL & ~E_DEPRECATED);
define('_PS_VERSION_', '8.2.0');

class Configuration
{
    public static $values = [];
    public static function get($key) { return self::$values[$key] ?? ''; }
}
class PrestaShopLogger
{
    public static $lines = [];
    public static function addLog($message, $severity = 1) { self::$lines[] = $message; }
}
class CheckoutStarted extends Exception {}
class Tools
{
    // The first PrestaShop call getUrl() makes once the webhook check has passed.
    public static function strtolower($s) { throw new CheckoutStarted(); }
}
class PaymentModule
{
    public $context;
    public function __construct()
    {
        $this->context = (object) ['link' => new class { public function getModuleLink($m, $c) { return 'https://shop.example/module/coinsnap/notify'; } },
            'language' => (object) ['iso_code' => 'en'], 'cart' => null];
    }
    public function trans($text, $params = [], $domain = '') { return $text; }
    public function l($text) { return $text; }
}
require __DIR__ . '/../coinsnap.php';

$failures = 0;
$check = function ($ok, $label) use (&$failures) { echo ($ok ? 'PASS ' : 'FAIL ') . $label . "\n"; if (!$ok) { $failures++; } };
$start = function ($storedWebhook) {
    Configuration::$values = ['COINSNAP_PROVIDER' => 'coinsnap', 'COINSNAP_STORE_ID' => 'STORE-1', 'COINSNAP_API_KEY' => 'cs-key-1234', 'COINSNAP_WEBHOOK' => $storedWebhook];
    PrestaShopLogger::$lines = [];
    try {
        return (new Coinsnap())->getUrl('');
    } catch (CheckoutStarted $e) {
        return 'checkout started';
    } catch (\Throwable $e) {
        return get_class($e) . ': ' . $e->getMessage();
    }
};
$notAvailable = 'index.php?controller=order&step=3&cgv=1&coinsnaperror=Payment method is not available#coinsnap-anchor';

foreach (['no stored webhook' => '', 'a stored webhook without a secret' => '{"id":"wh1","secret":"","url":"u"}',
    'a stored webhook without an id' => '{"secret":"s"}', 'a broken stored value' => 'not json'] as $case => $stored) {
    $url = $start($stored);
    $check($url === $notAvailable, "$case: the buyer is sent back with \"Payment method is not available\"");
    $check((bool) preg_grep('/the webhook is not connected/', PrestaShopLogger::$lines), "$case: the log says why");
}
$check($start('{"id":"wh1","secret":"whsec","url":"https://shop.example/module/coinsnap/notify"}') === 'checkout started',
    'a webhook stored by this or an earlier version: the checkout goes on');

echo $failures === 0 ? "OK (PHP " . PHP_VERSION . ")\n" : "$failures failure(s) (PHP " . PHP_VERSION . ")\n";
exit($failures === 0 ? 0 : 1);
