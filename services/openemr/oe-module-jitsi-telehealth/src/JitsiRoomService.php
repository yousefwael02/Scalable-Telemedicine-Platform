<?php

/**
 * Builds Jitsi room names and signed join links for an OpenEMR appointment.
 *
 * Security model:
 *  - Jitsi runs with ENABLE_AUTH=1, AUTH_TYPE=jwt, ENABLE_GUESTS=0, so nobody
 *    can join any room without a token signed with the shared secret.
 *  - Each token carries a `room` claim, which Prosody's token_verification
 *    module enforces: a token for appointment 12 cannot open appointment 13.
 *  - Room names include an HMAC of the appointment id, so they are not
 *    guessable from the appointment id alone.
 *  - Tokens are only issued inside a time window around the appointment and
 *    expire shortly after it ends.
 *
 * @package   Scalable-Telemedicine-Platform
 * @license   GNU General Public License 3
 */

namespace Telemedicine\OpenEMR\Modules\JitsiTelehealth;

final class JitsiRoomService
{
    public function __construct(private readonly JitsiConfig $config)
    {
    }

    public function roomNameForAppointment(int $eid): string
    {
        $digest = hash_hmac('sha256', 'appointment:' . $eid, $this->config->appSecret);
        // Jitsi lowercases room names; keep it lowercase and URL safe.
        return 'visit-' . $eid . '-' . substr($digest, 0, 16);
    }

    /**
     * Returns [start, end] of the period in which the room may be joined, or
     * null when the appointment date/time cannot be parsed.
     *
     * @return array{0: \DateTimeImmutable, 1: \DateTimeImmutable}|null
     */
    public function joinWindow(array $appt): ?array
    {
        $start = \DateTimeImmutable::createFromFormat(
            'Y-m-d H:i:s',
            ($appt['pc_eventDate'] ?? '') . ' ' . ($appt['pc_startTime'] ?? '')
        );
        if ($start === false) {
            return null;
        }
        $end = null;
        if (!empty($appt['pc_endTime'])) {
            $end = \DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $appt['pc_eventDate'] . ' ' . $appt['pc_endTime']) ?: null;
        }
        if ($end === null || $end <= $start) {
            $durationSeconds = max(900, (int) ($appt['pc_duration'] ?? 0));
            $end = $start->modify('+' . $durationSeconds . ' seconds');
        }
        return [
            $start->modify('-' . $this->config->joinWindowBeforeMinutes . ' minutes'),
            $end->modify('+' . $this->config->joinWindowAfterMinutes . ' minutes'),
        ];
    }

    public function isJoinable(array $appt, ?\DateTimeImmutable $now = null): bool
    {
        $window = $this->joinWindow($appt);
        if ($window === null) {
            return false;
        }
        $now ??= new \DateTimeImmutable();
        return $now >= $window[0] && $now <= $window[1];
    }

    /**
     * Signed URL that opens the appointment's room in Jitsi Meet.
     */
    public function joinUrl(array $appt, string $displayName, string $userId, ?string $email = null): string
    {
        $eid = (int) $appt['pc_eid'];
        $room = $this->roomNameForAppointment($eid);
        $window = $this->joinWindow($appt);
        $now = time();
        $expires = $window !== null ? $window[1]->getTimestamp() : $now + 3600;

        $user = ['id' => $userId, 'name' => $displayName];
        if (!empty($email)) {
            $user['email'] = $email;
        }

        $token = $this->signHs256([
            'aud' => 'jitsi',
            'iss' => $this->config->appId,
            'sub' => $this->config->xmppDomain,
            'room' => $room,
            'iat' => $now,
            'nbf' => $now - 60,
            'exp' => max($expires, $now + 300),
            'context' => ['user' => $user],
        ]);

        // Pre-fill the display name; the prejoin screen still lets the user
        // check camera and microphone before entering.
        return $this->config->publicUrl . '/' . rawurlencode($room)
            . '?jwt=' . rawurlencode($token)
            . '#userInfo.displayName=' . rawurlencode(json_encode($displayName));
    }

    private function signHs256(array $payload): string
    {
        $segments = [
            self::base64Url(json_encode(['alg' => 'HS256', 'typ' => 'JWT'])),
            self::base64Url(json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)),
        ];
        $signature = hash_hmac('sha256', implode('.', $segments), $this->config->appSecret, true);
        $segments[] = self::base64Url($signature);
        return implode('.', $segments);
    }

    private static function base64Url(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
