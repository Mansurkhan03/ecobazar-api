<?php

declare(strict_types=1);

use App\Component\Notification\Alerts;
use App\Component\Notification\Telegram;
use Doctrine\DBAL\DriverManager;

require __DIR__.'/../vendor/autoload.php';

if (getenv('TELEGRAM_CHAT_ID') !== '-456' || getenv('TELEGRAM_BOT_TOKEN') !== '123456:isolated_test_only') {
    exit(2);
}
$url = parse_url(getenv('DATABASE_URL'));
$db = DriverManager::getConnection(['driver' => 'pdo_mysql','host' => $url['host'],'user' => $url['user'],'password' => rawurldecode($url['pass']),'dbname' => ltrim($url['path'], '/')]);
$alerts = new Alerts($db, new Telegram('123:test', '-456', 'https://admin.test'));
$messages = [];
$accept = static function ($text) use (&$messages) {
    $messages[] = $text;
    return true;
};
assert($alerts->deliver(fn () => false) === 1);
assert($alerts->deliver($accept) === 0 && !$messages);
$db->executeStatement("UPDATE shop_alert SET due_at=0 WHERE sent_at IS NULL");
$alerts->deliver($accept);
$alerts->deliver($accept);
assert(count($messages) === 1);
assert(str_contains($messages[0], 'placed') && str_contains($messages[0], '/#/orders/') && str_contains($messages[0], '47500 UZS'));

foreach (['Market Street','isolated_test_only','@'] as $private) {
    assert(!str_contains($messages[0], $private));
}
echo "Verified Telegram retry, single delivery and redaction.\n";
