<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette;

use Flarum\Settings\SettingsRepositoryInterface;

/**
 * A keyed hash of the network a request came from (the /24 of an IPv4 address, the /64 of an IPv6
 * one), so a rating from the entrant's own home can be spotted without keeping anybody's address.
 */
class Network
{
    public function __construct(private readonly SettingsRepositoryInterface $settings)
    {
    }

    public function hash(mixed $ip): ?string
    {
        if (! is_string($ip) || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return null;
        }
        $packed = (string) inet_pton($ip);

        // An IPv4 address written as IPv6 (::ffff:a.b.c.d) is the IPv4 address.
        if (strlen($packed) === 16 && str_starts_with($packed, str_repeat("\0", 10)."\xff\xff")) {
            $packed = substr($packed, 12);
        }

        $network = strlen($packed) === 4 ? substr($packed, 0, 3) : substr($packed, 0, 8);
        // No key (the setting was removed): no hash, rather than one anyone could recompute.
        $key = Ids::text($this->settings->get('ernestdefoe-rosette.secret'));

        return $key === '' ? null : substr(hash_hmac('sha256', $network, $key), 0, 16);
    }
}
