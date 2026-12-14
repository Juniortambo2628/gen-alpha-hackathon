<?php

namespace App\Support;

/**
 * Looks up a domain's TXT records (DECISIONS 124). Kept in its own class so the tests can answer for the DNS.
 */
class DomainCheck
{
    /** @return list<string> the TXT values at this name */
    public function txt(string $name): array
    {
        $records = @dns_get_record($name, DNS_TXT) ?: [];

        return array_values(array_map(fn ($r) => (string) ($r['txt'] ?? implode('', $r['entries'] ?? [])), $records));
    }

    /** Whether _hatua.{domain} holds the organisation's token. */
    public function proves(string $domain, string $token): bool
    {
        return in_array($token, array_map('trim', $this->txt(Hosts::TXT_PREFIX.$domain)), true);
    }
}
