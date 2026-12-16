<?php

declare(strict_types=1);

namespace App\Push;

/**
 * Hands notifications to the push service of each browser (of Google, Mozilla, Apple or Microsoft).
 */
class PushSender
{
    /** If someone's phone is off for longer, it's not worth telling them anymore */
    private const HOURS_TO_DELIVER = 6;
    private const SECONDS_TO_WAIT = 5;

    /**
     * @param array<PushSubscription> $devices
     *
     * @return array<PushSubscription> devices that don't exist anymore
     */
    public function send(array $devices, array $message): array
    {
        if (empty($devices)) {
            return [];
        }
        $key = PushKeys::load();
        $text = json_encode($message, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);

        $all = curl_multi_init();
        $requests = [];
        foreach ($devices as $i => $device) {
            $requests[$i] = curl_init($device->endpoint);
            curl_setopt_array($requests[$i], [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => PushMessage::encrypt($text, $device),
                CURLOPT_HTTPHEADER => self::headers($device, $key, time()),
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_PROTOCOLS_STR => 'https',
                CURLOPT_CONNECTTIMEOUT => self::SECONDS_TO_WAIT,
                CURLOPT_TIMEOUT => self::SECONDS_TO_WAIT,
            ]);
            curl_multi_add_handle($all, $requests[$i]);
        }

        do {
            $status = curl_multi_exec($all, $running);
            if ($running) {
                curl_multi_select($all);
            }
        } while ($running && $status == CURLM_OK);

        $errors = [];
        while ($result = curl_multi_info_read($all)) {
            $errors[(int) array_search($result['handle'], $requests, true)] = curl_strerror($result['result']);
        }

        $gone = [];
        foreach ($requests as $i => $request) {
            $code = curl_getinfo($request, CURLINFO_RESPONSE_CODE);
            if (in_array($code, [403, 404, 410])) {
                $gone[] = $devices[$i];
            }
            if ($code < 200 || $code >= 300) {
                $reason = $code == 0 ? $errors[$i] ?? '' : substr((string) curl_multi_getcontent($request), 0, 200);
                error_log('Notification not sent: ' . $code . ' ' . $reason);
            }
        }

        return $gone;
    }

    /** @return array<string> */
    public static function headers(PushSubscription $device, EcKey $key, int $now): array
    {
        return [
            'Content-Type: application/octet-stream',
            'Content-Encoding: aes128gcm',
            'TTL: ' . self::HOURS_TO_DELIVER * 60 * 60,
            'Urgency: high',
            // a phone that was off only gets the latest one
            'Topic: turn',
            'Authorization: vapid t=' . self::token($device, $key, $now) . ', k=' . Base64Url::encode($key->public),
        ];
    }

    /** Proves who is sending this, see RFC 8292 */
    private static function token(PushSubscription $device, EcKey $key, int $now): string
    {
        $encode = fn (array $data) => Base64Url::encode(json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        $token = $encode(['typ' => 'JWT', 'alg' => 'ES256']) . '.' . $encode([
            'aud' => $device->origin(),
            'exp' => $now + 12 * 60 * 60,
            // contact details of the sender
            'sub' => url(''),
        ]);

        return $token . '.' . Base64Url::encode($key->sign($token));
    }
}