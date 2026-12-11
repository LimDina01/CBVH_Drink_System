<?php

namespace App\Services;

use App\Models\User;
use Composer\CaBundle\CaBundle;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TelegramService
{
    protected ?string $botToken;

    protected string $apiUrl;

    public function __construct()
    {
        $this->botToken = config('services.telegram.bot_token', env('TELEGRAM_BOT_TOKEN'));
        $this->apiUrl = "https://api.telegram.org/bot{$this->botToken}";
    }

    /**
     * Build an HTTP client configured with a cross-platform CA bundle for SSL verification.
     */
    protected function httpClient(): PendingRequest
    {
        return Http::withOptions([
            'verify' => CaBundle::getSystemCaRootBundlePath(),
        ]);
    }

    /**
     * Fetch the bot's own profile from Telegram to verify connectivity and token validity.
     */
    public function getMe(): ?array
    {
        if (empty($this->botToken)) {
            return null;
        }

        try {
            $response = $this->httpClient()->get("{$this->apiUrl}/getMe");

            return $response->successful() ? $response->json() : null;
        } catch (\Exception $e) {
            Log::error('TelegramService getMe failed: '.$e->getMessage());

            return null;
        }
    }

    /**
     * Register a Telegram webhook URL for receiving bot updates.
     */
    public function setWebhook(string $url): ?array
    {
        if (empty($this->botToken)) {
            return null;
        }

        try {
            $payload = ['url' => $url];
            $secret = config('services.telegram.webhook_secret');
            if (! empty($secret)) {
                $payload['secret_token'] = $secret;
            }

            $response = $this->httpClient()->post("{$this->apiUrl}/setWebhook", $payload);

            return $response->json();
        } catch (\Exception $e) {
            Log::error('TelegramService setWebhook failed: '.$e->getMessage());

            return null;
        }
    }

    /**
     * Fetch current webhook configuration from Telegram.
     */
    public function getWebhookInfo(): ?array
    {
        if (empty($this->botToken)) {
            return null;
        }

        try {
            $response = $this->httpClient()->get("{$this->apiUrl}/getWebhookInfo");

            return $response->successful() ? $response->json() : null;
        } catch (\Exception $e) {
            Log::error('TelegramService getWebhookInfo failed: '.$e->getMessage());

            return null;
        }
    }

    /**
     * Find an existing staff user already linked to this Telegram account.
     */
    public function findLinkedTelegramUser(string $chatId, ?string $username = null): ?User
    {
        $user = User::where('telegram_chat_id', $chatId)->first();
        if (! $user && $username) {
            // Only fall back to username if no chat ID is bound yet, preventing @username takeover of an already-bound account
            $user = User::where('telegram_username', $username)
                ->whereNull('telegram_chat_id')
                ->first();
            if ($user) {
                $user->update(['telegram_chat_id' => $chatId]);
            }
        }

        return $user;
    }

    /**
     * Validate Telegram initData and resolve a linked staff User (or null if first-time login needed).
     */
    public function resolveUserFromInitData(string $initData): ?User
    {
        $parsed = $this->validateInitData($initData);
        if (! $parsed || empty($parsed['user']['id'])) {
            return null;
        }

        return $this->findLinkedTelegramUser(
            (string) $parsed['user']['id'],
            $parsed['user']['username'] ?? null
        );
    }

    /**
     * Bind a validated Telegram initData identity to an authenticated staff User.
     */
    public function bindTelegramToUser(User $user, string $initData): bool
    {
        $parsed = $this->validateInitData($initData);
        if (! $parsed || empty($parsed['user']['id'])) {
            return false;
        }

        $chatId = (string) $parsed['user']['id'];
        $username = $parsed['user']['username'] ?? null;

        // Single-Device Lock: If user is ALREADY bound to a different Telegram account, refuse to overwrite!
        if (! empty($user->telegram_chat_id) && (string) $user->telegram_chat_id !== $chatId) {
            Log::warning("Blocked unauthorized Telegram re-bind for user {$user->id}. Existing: {$user->telegram_chat_id}, Attempted: {$chatId}");

            return false;
        }

        // Ensure one Telegram account is only linked to this active staff account
        User::where('telegram_chat_id', $chatId)
            ->where('id', '!=', $user->id)
            ->update([
                'telegram_chat_id' => null,
                'telegram_username' => null,
            ]);

        if ($username) {
            User::where('telegram_username', $username)
                ->where('id', '!=', $user->id)
                ->update([
                    'telegram_chat_id' => null,
                    'telegram_username' => null,
                ]);
        }

        $user->update([
            'telegram_chat_id' => $chatId,
            'telegram_username' => $username ?? $user->telegram_username,
        ]);

        return true;
    }

    /**
     * Unlink both chat ID and username so Telegram auto-login will not immediately re-authenticate.
     */
    public function unlinkUser(User $user): void
    {
        $user->update([
            'telegram_chat_id' => null,
            'telegram_username' => null,
        ]);
    }

    /**
     * Send a security warning to the genuine user's Telegram device when an unauthorized login attempt is blocked.
     */
    public function notifyUnauthorizedBindAttempt(User $user, ?string $attemptedUsername = null): void
    {
        if (empty($user->telegram_chat_id)) {
            return;
        }

        $empId = e($user->employee_id ?: $user->name);
        $usernameInfo = $attemptedUsername ? ' (@'.e($attemptedUsername).')' : '';
        $message = "🚨 <b>CBVH Security Alert</b>\n\n"
                 ."Someone attempted to sign in to your staff account (<b>{$empId}</b>) using another Telegram account{$usernameInfo}.\n\n"
                 ."🔒 <b>Action Taken:</b> The sign-in was blocked because your account is securely locked to this device.\n\n"
                 .'If this was not you, please notify HR or System Admin immediately to reset your password.';

        $this->sendMessage($user->telegram_chat_id, $message);
    }

    /**
     * Send a standard message with optional inline keyboard.
     */
    public function sendMessage(string|int $chatId, string $text, ?array $inlineKeyboard = null, string $parseMode = 'HTML'): ?array
    {
        if (empty($this->botToken)) {
            Log::warning("TelegramService: TELEGRAM_BOT_TOKEN is not configured. Message not sent: {$text}");

            return null;
        }

        $payload = [
            'chat_id' => $chatId,
            'text' => $text,
            'parse_mode' => $parseMode,
        ];

        if ($inlineKeyboard) {
            $payload['reply_markup'] = json_encode([
                'inline_keyboard' => $inlineKeyboard,
            ]);
        }

        try {
            $response = $this->httpClient()->post("{$this->apiUrl}/sendMessage", $payload);
            if (! $response->successful()) {
                Log::error('TelegramService sendMessage failed', ['response' => $response->json(), 'payload' => $payload]);
            }

            return $response->json();
        } catch (\Exception $e) {
            Log::error('TelegramService exception: '.$e->getMessage());

            return null;
        }
    }

    /**
     * Validate Telegram Mini App initData cryptographic HMAC-SHA256 signature.
     */
    public function validateInitData(string $initData): ?array
    {
        if (empty($this->botToken) || empty($initData)) {
            return null;
        }

        parse_str($initData, $data);

        if (! isset($data['hash'])) {
            return null;
        }

        $hash = $data['hash'];
        unset($data['hash']);

        // Sort keys alphabetically
        ksort($data);

        $dataCheckString = [];
        foreach ($data as $key => $value) {
            $dataCheckString[] = "{$key}={$value}";
        }
        $dataCheckString = implode("\n", $dataCheckString);

        // Secret key is HMAC-SHA256 of bot token with key "WebAppData"
        $secretKey = hash_hmac('sha256', $this->botToken, 'WebAppData', true);
        $calculatedHash = hash_hmac('sha256', $dataCheckString, $secretKey);

        if (hash_equals($calculatedHash, $hash)) {
            // Check auth_date not older than 24 hours (86400 seconds) to prevent replay attacks
            if (isset($data['auth_date']) && (time() - (int) $data['auth_date']) > 86400) {
                Log::warning('Telegram initData expired (auth_date older than 24h)');

                return null;
            }

            if (isset($data['user'])) {
                $data['user'] = json_decode($data['user'], true);
            }

            return $data;
        }

        return null;
    }

    /**
     * Format drink item options into clean readable text.
     */
    protected function formatDrinkOptions(?array $options): string
    {
        if (empty($options)) {
            return '';
        }

        $parts = [];
        foreach ($options as $key => $val) {
            if (is_array($val)) {
                $layer = $val['layer_km'] ?? $val['layer_en'] ?? ucfirst($key);
                $choice = $val['km'] ?? $val['en'] ?? '';
                $parts[] = "{$layer}: {$choice}";
            } else {
                $parts[] = ucfirst($key).': '.$val;
            }
        }

        return ' ('.implode(', ', $parts).')';
    }

    /**
     * Notification: New Drink Order -> Notify Baristas & Kitchen directly (no approval needed).
     */
    public function notifyBaristaForDrinkOrder($order): void
    {
        try {
            $order->loadMissing(['user', 'room', 'branch', 'items.drinkItem']);

            // Centralized kitchen: notify all linked baristas (HQ prepares both HQ and Branch orders)
            $baristas = User::where('role', 'barista')
                ->where('is_active', true)
                ->whereNotNull('telegram_chat_id')
                ->get();

            if ($baristas->isEmpty()) {
                return;
            }

            $typeBadge = match ($order->order_type) {
                'instant' => '⚡ QUICK DRINK',
                'extend' => "🔄 EXTEND / MORE (Ref #{$order->parent_order_id})",
                'recurring' => '🗓️ SCHEDULE ORDER',
                default => '📅 MEETING DRINK',
            };

            $when = e($order->delivery_time ? $order->delivery_time->format('d/M/Y, h:i A') : 'ASAP');
            $branchName = e($order->branch?->name ?? 'HQ');
            $location = e($order->room?->name ?? ($order->location_detail ?: 'Main Area'));
            $requesterName = e($order->user?->name ?? 'Staff');

            $text = "🔔 <b>{$typeBadge} — Order #{$order->id}</b>\n\n"
                  ."<b>Branch:</b> {$branchName}\n"
                  ."<b>Location:</b> {$location}\n"
                  ."<b>Requester:</b> {$requesterName}\n"
                  ."<b>Target Time:</b> {$when}\n";

            if ($order->extend_reason) {
                $text .= '<b>Reason:</b> '.e(ucfirst(str_replace('_', ' ', $order->extend_reason)))."\n";
            }

            $text .= "\n<b>Items:</b>\n";
            foreach ($order->items as $item) {
                $opts = e($this->formatDrinkOptions($item->selected_options));
                $drinkName = e($item->drinkItem?->name ?? $item->drink_name_snapshot ?? 'Drink');
                $text .= "• {$item->quantity}x <b>{$drinkName}</b>{$opts}\n";
            }

            if ($order->notes) {
                $text .= "\n<b>Notes:</b> ".e($order->notes)."\n";
            }

            $keyboard = [
                [
                    ['text' => '👍 Start Making (Package)', 'callback_data' => "barista_accept_{$order->id}"],
                ],
            ];

            foreach ($baristas as $barista) {
                $this->sendMessage($barista->telegram_chat_id, $text, $keyboard);
            }
        } catch (\Throwable $e) {
            Log::error("Failed to notify barista for order #{$order->id}: ".$e->getMessage());
        }
    }

    /**
     * Notification: Barista Finished Package -> Out for Delivery (User can confirm receipt).
     */
    public function notifyUserOrderInDelivery($order): void
    {
        try {
            $order->loadMissing(['user', 'room', 'branch']);
            if (! $order->user || ! $order->user->telegram_chat_id) {
                return;
            }

            $appUrl = config('services.telegram.webapp_url') ?: config('app.url');
            if (empty($appUrl) || str_starts_with($appUrl, 'http://localhost')) {
                $appUrl = 'https://drinks.cbvh66.com';
            }

            $roomName = e($order->room?->name ?? ($order->location_detail ?: 'CBVH Office'));
            $isBranch = $order->branch && ! $order->branch->is_hq;
            $minsText = $isBranch ? '30 minutes' : '10 minutes';

            $text = "🚚 <b>Drink Order #{$order->id} is OUT FOR DELIVERY!</b>\n\n"
                  ."📍 <b>Destination:</b> {$roomName}\n"
                  ."⏱️ Drinks will auto-complete in {$minsText} upon arrival.\n\n"
                  .'Tap below to view live order status or confirm receipt:';

            $keyboard = [
                [
                    ['text' => '📱 Open Mini App • បើកកម្មវិធី', 'web_app' => ['url' => $appUrl]],
                ],
            ];

            $this->sendMessage($order->user->telegram_chat_id, $text, $keyboard);
        } catch (\Throwable $e) {
            Log::error("Failed to notify user for order in delivery #{$order->id}: ".$e->getMessage());
        }
    }

    /**
     * Notification: Meeting/Admin order cancelled -> Alert Baristas so they don't prepare it by mistake.
     */
    public function notifyBaristaOrderCancelled($order, ?User $cancelledBy = null): void
    {
        try {
            $order->loadMissing(['user', 'branch', 'room', 'items.drinkItem']);

            $baristas = User::where('role', 'barista')
                ->where('is_active', true)
                ->whereNotNull('telegram_chat_id')
                ->get();

            $typeLabel = match ($order->order_type) {
                'meeting' => '📅 Meeting Drink',
                'extend' => '➕ Order More / Spilled',
                'recurring' => '📆 Schedule Order',
                default => '⚡ Quick Drink',
            };

            $branchName = e($order->branch?->name ?? 'CBVH');
            $roomName = e($order->room?->name ?? ($order->location_detail ?: 'Office'));
            $requesterName = e($order->user?->name ?? 'Staff');
            $whoCancelled = e($cancelledBy ? $cancelledBy->name : ($order->user?->name ?? 'Staff'));

            $text = "❌ <b>ORDER CANCELLED (#{$order->id})</b>\n\n"
                  ."<b>Type:</b> {$typeLabel}\n"
                  ."<b>Location:</b> {$branchName} — {$roomName}\n"
                  ."<b>Requester:</b> {$requesterName}\n"
                  ."<b>Cancelled By:</b> {$whoCancelled}\n";

            if ($order->delivery_time) {
                $text .= "<b>Meeting Time:</b> {$order->delivery_time->format('d M Y, h:i A')}\n";
            }

            $text .= "\n<b>Items:</b>\n";
            foreach ($order->items as $item) {
                $drinkName = e($item->drinkItem?->name ?? $item->drink_name_snapshot ?? 'Drink');
                $text .= "• {$item->quantity}x {$drinkName}\n";
            }

            $text .= "\n⚠️ <b>Please DO NOT prepare this order.</b>";

            foreach ($baristas as $barista) {
                $this->sendMessage($barista->telegram_chat_id, $text);
            }
        } catch (\Throwable $e) {
            Log::error("Failed to notify barista for cancelled order #{$order->id}: ".$e->getMessage());
        }
    }

    /**
     * Notification: Admin cancelled an order -> Inform the requester on Telegram.
     */
    public function notifyUserOrderCancelled($order, ?User $cancelledBy = null): void
    {
        try {
            $order->loadMissing(['user']);
            if (! $order->user || ! $order->user->telegram_chat_id) {
                return;
            }

            $byName = e($cancelledBy?->name ?? 'Admin');
            $text = "❌ <b>Drink Order #{$order->id} Cancelled</b>\n\n"
                  ."Cancelled by Admin ({$byName}).\n"
                  .'If your meeting moved to a new time or room, please place a new order in the Mini App.';

            $this->sendMessage($order->user->telegram_chat_id, $text);
        } catch (\Throwable $e) {
            Log::error("Failed to notify user for cancelled order #{$order->id}: ".$e->getMessage());
        }
    }
}
