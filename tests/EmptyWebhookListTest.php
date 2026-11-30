<?php
// Standalone test: php tests/EmptyWebhookListTest.php
// The Coinsnap API answers GET /stores/{id}/webhooks with HTTP 400 {"message":"No webhooks found."}
// for a store that has no webhook yet. That is an empty list, so the module can register its webhook.
// Every other error answer must still throw, so an outage is never taken for "no webhook".
if (PHP_SAPI !== 'cli') {
    exit;
}
define('_PS_VERSION_', 'test');
require __DIR__ . '/../library/loader.php';

final class EmptyWebhookListHttpClient implements \Coinsnap\Http\ClientInterface
{
    private $status;
    private $body;

    public function __construct(int $status, string $body)
    {
        $this->status = $status;
        $this->body = $body;
    }

    public function request(string $method, string $url, array $headers = [], string $body = ''): \Coinsnap\Http\ResponseInterface
    {
        return new \Coinsnap\Http\Response($this->status, $this->body, []);
    }
}

$failures = 0;
$check = function ($ok, $label) use (&$failures) {
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . "\n";
    if (!$ok) {
        $failures++;
    }
};
// The list, or the thrown exception.
$list = function (int $status, string $body) {
    $client = new \Coinsnap\Client\Webhook('https://app.coinsnap.io', 'key', new EmptyWebhookListHttpClient($status, $body));
    try {
        return $client->getWebhooks('store');
    } catch (\Throwable $e) {
        return $e;
    }
};

$check($list(400, '{"message":"No webhooks found."}') === [], '400 "No webhooks found." is an empty list');

$found = $list(200, '[{"id":"7","enabled":true,"url":"https://shop.example/hook","events":["New"]}]');
$check(is_array($found) && count($found) === 1 && $found[0]->getData()['id'] === '7', '200 list is still read');
$check($list(200, '[]') === [], '200 [] is an empty list');

$errors = [
    '401 still throws' => [401, '{"message":"Unauthorized"}'],
    '403 still throws' => [403, '{"message":"Forbidden"}'],
    '429 still throws' => [429, '{"message":"Too many requests"}'],
    '500 still throws' => [500, '{"error":"An error occurred while trying to get webhooks."}'],
    '400 with another message still throws' => [400, '{"message":"Store ID is required."}'],
    '400 with a longer message still throws' => [400, '{"message":"No webhooks found. Try again later."}'],
    '400 without JSON still throws' => [400, 'No webhooks found.'],
    '400 with an empty body still throws' => [400, ''],
    '404 with the same message still throws' => [404, '{"message":"No webhooks found."}'],
];
foreach ($errors as $label => $answer) {
    $result = $list($answer[0], $answer[1]);
    $check($result instanceof \Coinsnap\Exception\RequestException && $result->getCode() === $answer[0], $label);
}

echo $failures === 0 ? "OK (PHP " . PHP_VERSION . ")\n" : "$failures failure(s) (PHP " . PHP_VERSION . ")\n";
exit($failures === 0 ? 0 : 1);
