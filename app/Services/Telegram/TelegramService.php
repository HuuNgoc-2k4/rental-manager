<?php

namespace App\Services\Telegram;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Gửi tin nhắn / tệp qua Telegram Bot API bằng HTTP client có sẵn của Laravel (không thêm thư viện).
 */
class TelegramService
{
    public const API_BASE = 'https://api.telegram.org/bot';

    public const TIMEOUT_SECONDS = 15;

    /** Telegram giới hạn chú thích tệp 1024 ký tự. */
    public const CAPTION_LIMIT = 1024;

    /**
     * @return bool
     */
    public function isConfigured(): bool
    {
        return (bool) config('services.telegram.bot_token');
    }

    /**
     * Gửi tin nhắn chữ, hoặc gửi tệp kèm chú thích khi có $document.
     *
     * @param string $chatId
     * @param string $text
     * @param array{content: string, file_name: string}|null $document
     * @return void
     *
     * @throws \RuntimeException lỗi không chứa token để log được an toàn
     */
    public function send(string $chatId, string $text, ?array $document = null): void
    {
        $request = Http::timeout(self::TIMEOUT_SECONDS);

        try {
            $response = $document
                ? $request->attach('document', $document['content'], $document['file_name'])
                    ->post($this->url('sendDocument'), ['chat_id' => $chatId, 'caption' => mb_substr($text, 0, self::CAPTION_LIMIT)])
                : $request->post($this->url('sendMessage'), ['chat_id' => $chatId, 'text' => $text]);
        } catch (ConnectionException) {
            // Message gốc của Guzzle chứa URL có token nên không để lọt ra log.
            throw new \RuntimeException('Không kết nối được Telegram.');
        }

        if (!$response->successful()) {
            throw new \RuntimeException('Telegram từ chối: '.($response->json('description') ?? 'HTTP '.$response->status()));
        }
    }

    /**
     * @param string $method
     * @return string
     */
    private function url(string $method): string
    {
        return self::API_BASE.config('services.telegram.bot_token').'/'.$method;
    }
}
