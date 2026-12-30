<?php

namespace App\Support\Stats;

/**
 * Country of an IP address for the visit statistics. Only the two-letter code is kept;
 * the IP itself is thrown away.
 */
interface GeoIp
{
    /**
     * ISO 3166-1 alpha-2 code in upper case, or null when unknown.
     */
    public function country(string $ip): ?string;
}
