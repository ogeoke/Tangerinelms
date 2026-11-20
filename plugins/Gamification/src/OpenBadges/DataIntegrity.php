<?php

namespace Plugin\Gamification\OpenBadges;

/**
 * Data Integrity proofs, cryptosuite eddsa-rdfc-2022 (W3C), for Open Badges 3.0 credentials: the signature verifiers
 * check over the credential's RDF graph, canonicalized with RDFC-1.0, and an Ed25519 key published as a Multikey.
 *
 * There is no JSON-LD 1.1 processor for PHP, so the graph is built here from a fixed table of the terms our
 * credentials use, as the W3C credentials v2 and Open Badges 3.0.3 contexts define them (OpenBadgesService::CONTEXT).
 * Anything outside the table is refused, never signed: a new field on the credential needs its term added here, and
 * the unit test compares the output with jsonld.js. RDFC-1.0 is implemented up to first-degree hashes, which tell
 * apart every blank node our credentials have; a document needing the n-degree step is refused too.
 */
final class DataIntegrity
{
    public const CRYPTOSUITE = 'eddsa-rdfc-2022';

    private const OB = 'https://purl.imsglobal.org/spec/vc/ob/vocab.html#';
    private const CRED = 'https://www.w3.org/2018/credentials#';
    private const SCHEMA = 'https://schema.org/';
    private const SEC = 'https://w3id.org/security#';
    private const STATUS = 'https://www.w3.org/ns/credentials/status#';
    private const XSD = 'http://www.w3.org/2001/XMLSchema#';
    /** the Open Badges context types some values with an https XSD namespace; verifiers compute the same */
    private const XSD_OB = 'https://www.w3.org/2001/XMLSchema#';
    private const RDF_TYPE = 'http://www.w3.org/1999/02/22-rdf-syntax-ns#type';
    private const BASE58 = '123456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';

    /** property => [predicate IRI, 'id' (a node or IRI) | 'string' | datatype IRI] */
    private const TERMS = [
        'issuer' => [self::CRED . 'issuer', 'id'],
        'validFrom' => [self::CRED . 'validFrom', self::XSD . 'dateTime'],
        'validUntil' => [self::CRED . 'validUntil', self::XSD . 'dateTime'],
        'credentialSubject' => [self::CRED . 'credentialSubject', 'id'],
        'credentialStatus' => [self::CRED . 'credentialStatus', 'id'],
        'name' => [self::SCHEMA . 'name', 'string'],
        'description' => [self::SCHEMA . 'description', 'string'],
        'url' => [self::SCHEMA . 'url', self::XSD_OB . 'anyURI'],
        'caption' => [self::SCHEMA . 'caption', 'string'],
        'identifier' => [self::OB . 'identifier', 'id'],
        'identityHash' => [self::OB . 'identityHash', 'string'],
        'identityType' => [self::OB . 'identityType', 'string'],
        'hashed' => [self::OB . 'hashed', self::XSD_OB . 'boolean'],
        'salt' => [self::OB . 'salt', 'string'],
        'achievement' => [self::OB . 'achievement', 'id'],
        'achievementType' => [self::OB . 'achievementType', 'string'],
        'criteria' => [self::OB . 'Criteria', 'id'],
        'narrative' => [self::OB . 'narrative', 'string'],
        'creator' => [self::OB . 'creator', 'id'],
        'image' => [self::OB . 'image', 'id'],
        // Bitstring Status List: a credential's entry, and the list credential's subject
        'statusPurpose' => [self::STATUS . 'statusPurpose', 'string'],
        'statusListIndex' => [self::STATUS . 'statusListIndex', 'string'],
        'statusListCredential' => [self::STATUS . 'statusListCredential', 'id'],
        'encodedList' => [self::STATUS . 'encodedList', self::SEC . 'multibase'],
        // proof options
        'cryptosuite' => [self::SEC . 'cryptosuite', self::SEC . 'cryptosuiteString'],
        'created' => ['http://purl.org/dc/terms/created', self::XSD . 'dateTime'],
        'verificationMethod' => [self::SEC . 'verificationMethod', 'id'],
        'proofPurpose' => [self::SEC . 'proofPurpose', 'purpose'],
    ];
    private const TYPES = [
        'VerifiableCredential' => self::CRED . 'VerifiableCredential',
        'OpenBadgeCredential' => self::OB . 'OpenBadgeCredential',
        'Profile' => self::OB . 'Profile',
        'Achievement' => self::OB . 'Achievement',
        'AchievementSubject' => self::OB . 'AchievementSubject',
        'IdentityObject' => self::OB . 'IdentityObject',
        'Image' => self::OB . 'Image',
        'BitstringStatusListEntry' => self::STATUS . 'BitstringStatusListEntry',
        'BitstringStatusListCredential' => self::STATUS . 'BitstringStatusListCredential',
        'BitstringStatusList' => self::STATUS . 'BitstringStatusList',
        'DataIntegrityProof' => self::SEC . 'DataIntegrityProof',
    ];

    /**
     * The credential with a Data Integrity proof added (any proof it had is replaced).
     *
     * @param string $secretKey Ed25519 secret key (sodium, 64 bytes)
     * @param string $created   the proof's time (xsd:dateTime, UTC)
     */
    public static function sign(array $credential, string $secretKey, string $verificationMethod, string $created): array
    {
        unset($credential['proof']);
        $options = ['type' => 'DataIntegrityProof', 'cryptosuite' => self::CRYPTOSUITE, 'created' => $created,
            'verificationMethod' => $verificationMethod, 'proofPurpose' => 'assertionMethod'];
        $signature = sodium_crypto_sign_detached(self::hashData($credential, $options), $secretKey);
        $credential['proof'] = $options + ['proofValue' => 'z' . self::base58($signature)];
        return $credential;
    }

    /** Whether the credential's proof is a valid eddsa-rdfc-2022 signature by this Ed25519 public key (32 bytes). */
    public static function verify(array $signed, string $publicKey): bool
    {
        $proof = $signed['proof'] ?? null;
        if (!is_array($proof) || ($proof['cryptosuite'] ?? '') !== self::CRYPTOSUITE || !is_string($proof['proofValue'] ?? null)
            || ($proof['proofValue'][0] ?? '') !== 'z') {
            return false;
        }
        $signature = self::base58Decode(substr($proof['proofValue'], 1));
        unset($signed['proof'], $proof['proofValue']);
        try {
            return $signature !== null && strlen($signature) === SODIUM_CRYPTO_SIGN_BYTES
                && sodium_crypto_sign_verify_detached($signature, self::hashData($signed, $proof), $publicKey);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** An Ed25519 public key as a Multikey publicKeyMultibase (z6Mk...). */
    public static function multikey(string $publicKey): string
    {
        return 'z' . self::base58("\xed\x01" . $publicKey);
    }

    /** The RDFC-1.0 canonical N-Quads of a document built from the known terms. */
    public static function canonicalize(array $doc): string
    {
        if (($doc['@context'] ?? null) !== OpenBadgesService::CONTEXT) {
            throw new \RuntimeException('The term table only knows the Open Badges credential context.');
        }
        $quads = [];
        $blank = 0;
        self::node($doc, $quads, $blank);
        $quads = array_values(array_unique($quads, SORT_REGULAR));

        // RDFC-1.0: first-degree hash of every blank node, labels issued in hash order
        $hashes = [];
        foreach ($quads as $q) {
            foreach ([$q[0], $q[2]] as $term) {
                if (is_string($term) && strpos($term, '_:') === 0 && !isset($hashes[$term])) {
                    $lines = [];
                    foreach ($quads as $r) {
                        if ($r[0] === $term || $r[2] === $term) {
                            $lines[] = self::line($r, static fn(string $b): string => $b === $term ? '_:a' : '_:z');
                        }
                    }
                    sort($lines, SORT_STRING);
                    $hashes[$term] = hash('sha256', implode('', $lines));
                }
            }
        }
        if (count(array_unique($hashes)) !== count($hashes)) {
            // ponytail: n-degree hashing not implemented; our credentials never need it
            throw new \RuntimeException('The credential cannot be canonicalized (indistinguishable blank nodes).');
        }
        asort($hashes, SORT_STRING);
        $labels = array_flip(array_keys($hashes));
        $lines = array_map(static fn(array $q): string => self::line($q, static fn(string $b): string => '_:c14n' . $labels[$b]), $quads);
        sort($lines, SORT_STRING);
        return implode('', array_unique($lines));
    }

    private static function hashData(array $document, array $options): string
    {
        $options = ['@context' => $document['@context'] ?? null] + $options;
        return hash('sha256', self::canonicalize($options), true) . hash('sha256', self::canonicalize($document), true);
    }

    /**
     * Adds a JSON-LD node's quads; returns its subject (an IRI, or a blank node label).
     * Each quad is [subject, predicate, object] where object is an IRI/blank string or ['literal', value, datatype].
     */
    private static function node(array $node, array &$quads, int &$blank): string
    {
        $subject = isset($node['id']) ? self::iri($node['id']) : '_:b' . $blank++;
        foreach ($node as $key => $value) {
            if ($key === '@context' || $key === 'id') {
                continue;
            }
            if ($key === 'type') {
                foreach ((array)$value as $type) {
                    if (!isset(self::TYPES[$type])) {
                        throw new \RuntimeException('Unknown type for the credential proof: ' . $type);
                    }
                    $quads[] = [$subject, self::RDF_TYPE, self::TYPES[$type]];
                }
                continue;
            }
            if (!isset(self::TERMS[$key])) {
                throw new \RuntimeException('Unknown term for the credential proof: ' . $key);
            }
            [$predicate, $kind] = self::TERMS[$key];
            $values = is_array($value) && array_is_list($value) ? $value : [$value];
            foreach ($values as $v) {
                if ($kind === 'id') {
                    $object = is_array($v) ? self::node($v, $quads, $blank) : self::iri((string)$v);
                } elseif ($kind === 'purpose') {
                    $object = self::SEC . $v;
                } elseif (is_bool($v)) {
                    $object = ['literal', $v ? 'true' : 'false', $kind];
                } elseif (is_string($v)) {
                    $object = ['literal', $v, $kind === 'string' ? null : $kind];
                } else {
                    throw new \RuntimeException('Unsupported value for the credential proof: ' . $key);
                }
                $quads[] = [$subject, $predicate, $object];
            }
        }
        return $subject;
    }

    private static function iri(string $iri): string
    {
        if ($iri === '' || preg_match('/[\x00-\x20<>"{}|^`\\\\]/', $iri) || strpos($iri, '_:') === 0 || !preg_match('/^[a-z][a-z0-9+.-]*:/i', $iri)) {
            throw new \RuntimeException('Not an absolute IRI: ' . $iri);
        }
        return $iri;
    }

    /** One N-Quads line; $label renames blank nodes. */
    private static function line(array $q, callable $label): string
    {
        $term = static fn(string $t): string => strpos($t, '_:') === 0 ? $label($t) : '<' . $t . '>';
        $object = is_array($q[2])
            ? '"' . self::escape($q[2][1]) . '"' . ($q[2][2] !== null ? '^^<' . $q[2][2] . '>' : '')
            : $term($q[2]);
        return $term($q[0]) . ' <' . $q[1] . '> ' . $object . " .\n";
    }

    /** Canonical N-Quads string escaping (as RDFC-1.0 / rdf-canonize). */
    private static function escape(string $s): string
    {
        return preg_replace_callback('/[\x00-\x1F\x7F"\\\\]/', static function (array $m): string {
            $map = ["\x08" => '\b', "\t" => '\t', "\n" => '\n', "\x0C" => '\f', "\r" => '\r', '"' => '\"', '\\' => '\\\\'];
            return $map[$m[0]] ?? sprintf('\u%04X', ord($m[0]));
        }, $s);
    }

    public static function base58(string $bytes): string
    {
        $digits = [];
        foreach (unpack('C*', $bytes) ?: [] as $byte) {
            $carry = $byte;
            foreach ($digits as $i => $d) {
                $carry += $d << 8;
                $digits[$i] = $carry % 58;
                $carry = intdiv($carry, 58);
            }
            while ($carry > 0) {
                $digits[] = $carry % 58;
                $carry = intdiv($carry, 58);
            }
        }
        $zeros = strspn($bytes, "\0");
        $out = str_repeat('1', $zeros);
        for ($i = count($digits) - 1; $i >= 0; $i--) {
            $out .= self::BASE58[$digits[$i]];
        }
        return $out;
    }

    public static function base58Decode(string $text): ?string
    {
        $bytes = [];
        for ($k = 0, $n = strlen($text); $k < $n; $k++) {
            $carry = strpos(self::BASE58, $text[$k]);
            if ($carry === false) {
                return null;
            }
            foreach ($bytes as $i => $b) {
                $carry += $b * 58;
                $bytes[$i] = $carry & 0xff;
                $carry >>= 8;
            }
            while ($carry > 0) {
                $bytes[] = $carry & 0xff;
                $carry >>= 8;
            }
        }
        return str_repeat("\0", strspn($text, '1')) . pack('C*', ...array_reverse($bytes));
    }
}
