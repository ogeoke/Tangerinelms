<?php

namespace Plugin\KnowledgeAssistant\Core\Ai;

/**
 * Decides whether the server may call an address an administrator typed in. The AI services reached this way run on the server's
 * own network position, so an address must not be a way to reach what is only meant to be seen from inside:
 *
 *  - cloud metadata and link-local addresses (169.254.x.x, fe80::, 100.100.100.200 ...) are never allowed;
 *  - private addresses (localhost, 10.x, 172.16-31.x, 192.168.x, fc00::/7, names that resolve there) are allowed only when the
 *    platform administrator has switched on "allow private endpoints", and then over http or https;
 *  - any other address must be https.
 *
 * Names are resolved here and every address they resolve to is checked; the first one is handed back so the call can be pinned to it
 * (the name cannot be pointed somewhere else between the check and the call).
 */
final class EndpointGuard
{
    /** @var callable|null fn(string $host): string[] for tests; the default asks the system resolver */
    public static $resolver = null;

    /**
     * @return array{ok:bool, error:string, base:string, host:string, port:int, ip:string, secure:bool, private:bool}
     */
    public static function check(string $url, bool $allowPrivate): array
    {
        $fail = static function (string $error): array {
            return ['ok' => false, 'error' => $error, 'base' => '', 'host' => '', 'port' => 0, 'ip' => '', 'secure' => true, 'private' => false];
        };
        $url = trim($url);
        $parts = $url === '' ? false : parse_url($url);
        if ($parts === false || empty($parts['host']) || !in_array(strtolower((string)($parts['scheme'] ?? '')), ['http', 'https'], true)) {
            return $fail('The address must start with https:// (or http:// for a local model).');
        }
        if (isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            return $fail('The address must not contain a user name, a query or a fragment.');
        }
        $secure = strtolower($parts['scheme']) === 'https';
        $host = strtolower(trim((string)$parts['host'], '[]'));
        $port = (int)($parts['port'] ?? ($secure ? 443 : 80));
        if ($port < 1 || $port > 65535) {
            return $fail('The port of the address is not valid.');
        }
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : self::resolve($host);
        if (!$ips) {
            return $fail('The address could not be found (its name does not resolve).');
        }
        $private = false;
        foreach ($ips as $ip) {
            $class = self::classify($ip);
            if ($class === 'blocked') {
                return $fail('That address is never allowed (it points to a link-local, metadata or reserved address).');
            }
            $private = $private || $class === 'private';
        }
        if ($private && !$allowPrivate) {
            return $fail('That address is on a private network. The platform administrator must switch on "allow private endpoints" (knowledgeassistant_allow_private_endpoints) to use a local model.');
        }
        if (!$secure && !$private) {
            return $fail('A service on the internet must be reached over https://.');
        }
        $path = rtrim((string)($parts['path'] ?? ''), '/');

        $hostPart = filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? '[' . $host . ']' : $host;

        return ['ok' => true, 'error' => '', 'base' => strtolower($parts['scheme']) . '://' . $hostPart . (isset($parts['port']) ? ':' . $port : '') . $path,
            'host' => $host, 'port' => $port, 'ip' => $ips[0], 'secure' => $secure, 'private' => $private];
    }

    /** @return string 'blocked' (never), 'private' (only when allowed) or 'public' */
    public static function classify(string $ip): string
    {
        $bin = @inet_pton($ip);
        if ($bin === false) {
            return 'blocked';
        }
        if (strlen($bin) === 16) {
            // an IPv4 address written in IPv6 form is judged as the IPv4 address
            if (substr($bin, 0, 12) === "\0\0\0\0\0\0\0\0\0\0\xff\xff") {
                return self::classify(inet_ntop(substr($bin, 12)));
            }
            if ($bin === str_repeat("\0", 16)) {
                return 'blocked';
            }
            if ($bin === str_repeat("\0", 15) . "\1") {
                return 'private';
            }
            $first = ord($bin[0]);
            $second = ord($bin[1]);
            if ($first === 0xfe && ($second & 0xc0) === 0x80) {
                return 'blocked'; // fe80::/10 link-local
            }
            if ($first === 0xff) {
                return 'blocked'; // multicast
            }
            if ($bin === inet_pton('fd00:ec2::254')) {
                return 'blocked'; // the AWS metadata address
            }

            return ($first & 0xfe) === 0xfc ? 'private' : 'public'; // fc00::/7
        }
        $long = ip2long($ip);
        if ($long === false) {
            return 'blocked';
        }
        $in = static function (string $cidr) use ($long): bool {
            [$net, $bits] = explode('/', $cidr);
            $mask = $bits == 0 ? 0 : (~((1 << (32 - (int)$bits)) - 1)) & 0xffffffff;

            return (($long & $mask) === (ip2long($net) & $mask));
        };
        if ($ip === '100.100.100.200' || $in('0.0.0.0/8') || $in('169.254.0.0/16') || $in('224.0.0.0/3')) {
            return 'blocked';
        }
        if ($in('127.0.0.0/8') || $in('10.0.0.0/8') || $in('172.16.0.0/12') || $in('192.168.0.0/16') || $in('100.64.0.0/10')) {
            return 'private';
        }

        return 'public';
    }

    /** @return string[] */
    private static function resolve(string $host): array
    {
        if (self::$resolver !== null) {
            return array_values((array)(self::$resolver)($host));
        }
        $ips = [];
        foreach ((array)@gethostbynamel($host) as $ip) {
            $ips[] = $ip;
        }
        foreach ((array)@dns_get_record($host, DNS_AAAA) as $record) {
            if (!empty($record['ipv6'])) {
                $ips[] = $record['ipv6'];
            }
        }

        return $ips;
    }
}
