<?php

/**
 * Runtime configuration, read from environment variables so the same image
 * can be promoted between environments (docker compose, Kubernetes secrets).
 *
 * @package   Scalable-Telemedicine-Platform
 * @license   GNU General Public License 3
 */

namespace Telemedicine\OpenEMR\Modules\JitsiTelehealth;

final class JitsiConfig
{
    public function __construct(
        /** Public base URL of the Jitsi web frontend, e.g. https://meet.example.com */
        public readonly string $publicUrl,
        /** JWT "iss" claim; must equal JWT_APP_ID configured in Jitsi/Prosody */
        public readonly string $appId,
        /** Shared HS256 secret; must equal JWT_APP_SECRET configured in Jitsi/Prosody */
        public readonly string $appSecret,
        /** XMPP domain Jitsi serves, used as the JWT "sub" claim (meet.jitsi in docker-jitsi-meet) */
        public readonly string $xmppDomain,
        /** Calendar category constant that marks an appointment as a video visit */
        public readonly string $categoryConstant,
        /** Minutes before the appointment start that the room may be joined */
        public readonly int $joinWindowBeforeMinutes,
        /** Minutes after the appointment end that the room may still be joined */
        public readonly int $joinWindowAfterMinutes,
    ) {
    }

    public static function fromEnvironment(): self
    {
        return new self(
            publicUrl: rtrim(self::env('JITSI_PUBLIC_URL', ''), '/'),
            appId: self::env('JITSI_JWT_APP_ID', ''),
            appSecret: self::env('JITSI_JWT_APP_SECRET', ''),
            xmppDomain: self::env('JITSI_XMPP_DOMAIN', 'meet.jitsi'),
            categoryConstant: self::env('JITSI_VIDEO_CATEGORY', 'jitsi_video_visit'),
            joinWindowBeforeMinutes: (int) self::env('JITSI_JOIN_WINDOW_BEFORE_MINUTES', '30'),
            joinWindowAfterMinutes: (int) self::env('JITSI_JOIN_WINDOW_AFTER_MINUTES', '60'),
        );
    }

    public function isComplete(): bool
    {
        return $this->publicUrl !== '' && $this->appId !== '' && $this->appSecret !== '';
    }

    private static function env(string $name, string $default): string
    {
        $value = getenv($name);
        return ($value === false || $value === '') ? $default : $value;
    }
}
