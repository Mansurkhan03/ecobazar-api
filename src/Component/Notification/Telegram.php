<?php

declare(strict_types=1);

namespace App\Component\Notification;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Throwable;

use function curl_exec;
use function curl_getinfo;
use function curl_init;
use function curl_setopt_array;
use function http_build_query;
use function is_string;
use function json_decode;
use function preg_match;

final readonly class Telegram
{
    public function __construct(
        #[Autowire('%env(default::TELEGRAM_BOT_TOKEN)%')] private ?string $token,
        #[Autowire('%env(default::TELEGRAM_CHAT_ID)%')] public ?string $chat,
        #[Autowire('%env(default::SHOP_ADMIN_URL)%')] public ?string $admin,
    ) {
    }

    public function ready(): bool
    {
        return preg_match('/^[0-9]+:[A-Za-z0-9_-]+$/D', (string)$this->token)
            && preg_match('/^-?[1-9][0-9]{0,19}$/D', (string)$this->chat)
            && preg_match('~^https?://[a-z0-9.-]+(:[0-9]+)?(/[a-z0-9_/.-]*)?$~iD', (string)$this->admin);
    }

    public function send(string $message): bool
    {
        if (!$this->ready()) {
            return false;
        }

        try {
            // Keep the secret URL out of HTTP traces, exceptions and console output.
            $client = curl_init('https://api.telegram.org/bot'.$this->token.'/sendMessage');
            curl_setopt_array($client, [
                CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 8,
                CURLOPT_POSTFIELDS => http_build_query(['chat_id' => $this->chat,'text' => $message,'disable_web_page_preview' => 'true']),
            ]);
            $response = curl_exec($client);
            return curl_getinfo($client, CURLINFO_RESPONSE_CODE) === 200 && is_string($response) && (json_decode($response)->ok ?? false) === true;
        } catch (Throwable) {
            return false;
        }
    }
}
