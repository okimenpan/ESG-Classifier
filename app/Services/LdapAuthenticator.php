<?php

namespace App\Services;

use App\Exceptions\LdapUnavailableException;
use LDAP\Connection;

/**
 * Verifies credentials against the internal KemenPAN-RB LDAP directory.
 */
class LdapAuthenticator
{
    /** LDAP result code for a wrong DN / password combination. */
    private const int INVALID_CREDENTIALS = 49;

    /**
     * Bind as the given user. Returns the directory profile on success and null on wrong credentials.
     *
     * @return array{name: string, email: string}|null
     *
     * @throws LdapUnavailableException when no configured LDAP host can be reached
     */
    public function authenticate(string $uid, string $password): ?array
    {
        // An empty password makes ldap_bind() perform an anonymous bind that "succeeds" for any uid.
        if ($uid === '' || $password === '') {
            return null;
        }

        if (! extension_loaded('ldap')) {
            throw new LdapUnavailableException('PHP ldap extension is not loaded.');
        }

        $distinguishedName = 'uid='.ldap_escape($uid, '', LDAP_ESCAPE_DN).','.config('services.ldap.base_dn');

        foreach (config('services.ldap.hosts', []) as $host) {
            $connection = $this->connect($host);
            if ($connection === null) {
                continue;
            }

            try {
                if (@ldap_bind($connection, $distinguishedName, $password)) {
                    return $this->profile($connection, $distinguishedName, $uid);
                }

                // Wrong credentials are final: do not retry them on the other hosts.
                if (ldap_errno($connection) === self::INVALID_CREDENTIALS) {
                    return null;
                }
            } finally {
                @ldap_unbind($connection);
            }
        }

        throw new LdapUnavailableException('No LDAP host could be reached.');
    }

    private function connect(string $host): ?Connection
    {
        $uri = str_contains($host, '://') ? $host : 'ldap://'.$host;
        $connection = @ldap_connect($uri);
        if (! $connection) {
            return null;
        }

        ldap_set_option($connection, LDAP_OPT_PROTOCOL_VERSION, 3);
        ldap_set_option($connection, LDAP_OPT_REFERRALS, 0);
        ldap_set_option($connection, LDAP_OPT_NETWORK_TIMEOUT, (int) config('services.ldap.timeout', 5));

        if (config('services.ldap.start_tls') && ! str_starts_with($uri, 'ldaps://') && ! @ldap_start_tls($connection)) {
            @ldap_unbind($connection);

            return null;
        }

        return $connection;
    }

    /**
     * Read the bound user's own entry for a display name; falls back to the uid.
     *
     * @return array{name: string, email: string}
     */
    private function profile(Connection $connection, string $distinguishedName, string $uid): array
    {
        $name = $uid;
        $result = @ldap_read($connection, $distinguishedName, '(objectClass=*)', ['cn', 'displayName']);
        if ($result) {
            $entry = ldap_get_entries($connection, $result)[0] ?? [];
            $name = $entry['displayname'][0] ?? $entry['cn'][0] ?? $uid;
        }

        return ['name' => $name, 'email' => $uid.'@'.config('services.ldap.domain')];
    }
}
