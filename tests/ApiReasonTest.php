<?php
// Standalone test: php tests/ApiReasonTest.php
// When the payment server refuses a request, its reason ("Webhook URL must be a valid HTTPS URL",
// "This store has reached its webhook limit") goes to the log and the settings page as short plain text.
if (PHP_SAPI !== 'cli') {
    exit;
}
define('_PS_VERSION_', 'test');
require __DIR__ . '/../library/loader.php';
require __DIR__ . '/../classes/CoinsnapApiReason.php';

$failures = 0;
$check = function ($ok, $label) use (&$failures) {
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . "\n";
    if (!$ok) {
        $failures++;
    }
};
$refusal = function (int $status, string $body) {
    return new \Coinsnap\Exception\RequestException('POST', 'https://app.coinsnap.io/api/v1/stores/store/webhooks', $status, $body);
};

$e = $refusal(400, '{"message":"Webhook URL must be a valid HTTPS URL","field":"url"}');
$check(CoinsnapApiReason::fromException($e) === 'Webhook URL must be a valid HTTPS URL', 'reason is the API message');
$check(CoinsnapApiReason::forLog($e) === 'status 400: Webhook URL must be a valid HTTPS URL', 'log line has status and message');
$check(CoinsnapApiReason::forMerchant($e) === ' The server answered (400): Webhook URL must be a valid HTTPS URL', 'merchant text has status and message');

$e = $refusal(403, '{"message":"This store has reached its webhook limit. Please contact support to raise it."}');
$check(strpos(CoinsnapApiReason::forMerchant($e), '(403): This store has reached its webhook limit.') !== false, '403 limit reason is passed on');

$e = $refusal(500, '<html>Bad gateway</html>');
$check(CoinsnapApiReason::fromException($e) === '', 'no reason without a JSON message');
$check(CoinsnapApiReason::forLog($e) === 'status 500', 'log line without a reason has the status only');
$check(CoinsnapApiReason::forMerchant($e) === '', 'merchant text is empty without a reason');

$check(CoinsnapApiReason::fromException($refusal(400, '{"message":["a","b"]}')) === '', 'a message that is not text is ignored');
$check(CoinsnapApiReason::fromException($refusal(400, '{"message":"' . "\xC3\x28" . '"}')) === '', 'invalid UTF-8 is ignored');
$check(CoinsnapApiReason::fromException(new \RuntimeException('could not connect to secret-host')) === '', 'other errors give no reason');
$check(CoinsnapApiReason::forLog(new \RuntimeException('x')) === 'status 0', 'other errors log status 0');

$e = $refusal(400, json_encode(['message' => "<b>Not</b>\n<script>alert(1)</script> reachable\t now"]));
$check(CoinsnapApiReason::fromException($e) === 'Not alert(1) reachable now', 'tags and line breaks are removed');

$long = CoinsnapApiReason::fromException($refusal(400, json_encode(['message' => str_repeat('é', 500)])));
$check(preg_match('//u', $long) === 1 && preg_match_all('/./u', $long) === 200 && substr($long, -3) === '...', 'long reason is cut to 200 characters');
$exact = CoinsnapApiReason::fromException($refusal(400, json_encode(['message' => str_repeat('a', 200)])));
$check($exact === str_repeat('a', 200), '200 characters are kept whole');

echo $failures === 0 ? "OK (PHP " . PHP_VERSION . ")\n" : "$failures failure(s) (PHP " . PHP_VERSION . ")\n";
exit($failures === 0 ? 0 : 1);
