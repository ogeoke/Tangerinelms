<?php

namespace Plugin\Gamification\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Plugin\Gamification\OpenBadges\DataIntegrity;

/**
 * Data Integrity proofs (eddsa-rdfc-2022). The golden values come from independent implementations: the canonical
 * N-Quads hash from jsonld.js (RDFC-1.0), and the signature was accepted by Digital Bazaar's @digitalbazaar/vc with
 * the eddsa-rdfc-2022 cryptosuite. A change to the credential's shape or the term table that breaks either fails here.
 */
final class DataIntegrityTest extends TestCase
{
    private const SAMPLE = <<<'JSON'
{
    "@context": [
        "https://www.w3.org/ns/credentials/v2",
        "https://purl.imsglobal.org/spec/ob/v3p0/context-3.0.3.json"
    ],
    "id": "https://lms.example.org/openbadges.php?ob=credential&id=1",
    "type": [
        "VerifiableCredential",
        "OpenBadgeCredential"
    ],
    "issuer": {
        "id": "https://lms.example.org/openbadges.php?ob=issuer",
        "type": [
            "Profile"
        ],
        "name": "Example \"Academy\"",
        "url": "https://lms.example.org"
    },
    "validFrom": "2026-01-02T03:04:05Z",
    "name": "Tab\there, line\nbreak, back\\slash, bell\u0007, émoji 🏅",
    "credentialSubject": {
        "type": [
            "AchievementSubject"
        ],
        "identifier": [
            {
                "type": "IdentityObject",
                "identityHash": "sha256$abc",
                "identityType": "emailAddress",
                "hashed": true,
                "salt": "00ff"
            }
        ],
        "achievement": {
            "id": "https://lms.example.org/openbadges.php?ob=achievement&id=7",
            "type": [
                "Achievement"
            ],
            "achievementType": "Badge",
            "name": "Seven",
            "description": "Seven.",
            "criteria": {
                "narrative": "Do seven things."
            },
            "creator": {
                "id": "https://lms.example.org/openbadges.php?ob=issuer",
                "type": [
                    "Profile"
                ],
                "name": "Example \"Academy\"",
                "url": "https://lms.example.org"
            },
            "image": {
                "id": "https://lms.example.org/files/b7.png",
                "type": "Image",
                "caption": "Seven"
            }
        }
    },
    "credentialStatus": {
        "id": "https://lms.example.org/openbadges.php?ob=status#42",
        "type": "BitstringStatusListEntry",
        "statusPurpose": "revocation",
        "statusListIndex": "42",
        "statusListCredential": "https://lms.example.org/openbadges.php?ob=status"
    }
}
JSON;
    private const SEED = "\x07\x07\x07\x07\x07\x07\x07\x07\x07\x07\x07\x07\x07\x07\x07\x07\x07\x07\x07\x07\x07\x07\x07\x07\x07\x07\x07\x07\x07\x07\x07\x07";
    private const VM = 'https://lms.example.org/openbadges.php?ob=key&kid=00';

    private static function sample(): array
    {
        return json_decode(self::SAMPLE, true, 512, JSON_THROW_ON_ERROR);
    }

    public function testCanonicalFormMatchesJsonLdJs(): void
    {
        $this->assertSame('0be8f0227d66ba58bf63177e81e02272dc1a11741595a94479d8396b949468d9', hash('sha256', DataIntegrity::canonicalize(self::sample())));
    }

    public function testStatusListCredentialCanonicalFormMatchesJsonLdJs(): void
    {
        $list = json_decode(<<<'JSON'
{
    "@context": [
        "https://www.w3.org/ns/credentials/v2",
        "https://purl.imsglobal.org/spec/ob/v3p0/context-3.0.3.json"
    ],
    "id": "https://lms.example.org/openbadges.php?ob=status",
    "type": [
        "VerifiableCredential",
        "BitstringStatusListCredential"
    ],
    "issuer": {
        "id": "https://lms.example.org/openbadges.php?ob=issuer",
        "type": [
            "Profile"
        ],
        "name": "X"
    },
    "validFrom": "2026-01-02T03:04:05Z",
    "credentialSubject": {
        "id": "https://lms.example.org/openbadges.php?ob=status#list",
        "type": "BitstringStatusList",
        "statusPurpose": "revocation",
        "encodedList": "uH4sI"
    }
}
JSON, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('176522cf8a8deb6633b29d862024434426bc7da5c6dcc572bb7c8b6c0c266e9d', hash('sha256', DataIntegrity::canonicalize($list)));
    }

    public function testSignatureMatchesTheOneAnIndependentVerifierAccepted(): void
    {
        $pair = sodium_crypto_sign_seed_keypair(self::SEED);
        $signed = DataIntegrity::sign(self::sample(), sodium_crypto_sign_secretkey($pair), self::VM, '2026-01-02T03:04:05Z');
        $this->assertSame([
            'type' => 'DataIntegrityProof', 'cryptosuite' => 'eddsa-rdfc-2022', 'created' => '2026-01-02T03:04:05Z',
            'verificationMethod' => self::VM, 'proofPurpose' => 'assertionMethod',
            'proofValue' => 'z4gJ3xSUv7rVzCKuaWZ5RC1YinvomU1atuUuWAaPn2YqsNZ1bAgKUHcHz5TcGJPPuyL5VzSsLkxiS9k31NoMGSTmB',
        ], $signed['proof']);
        $this->assertSame('z6MkvDqGT54cXesYGvABpF1UapVNwjCqRcafi4Px6Thv5T3Z', DataIntegrity::multikey(sodium_crypto_sign_publickey($pair)));
        $this->assertTrue(DataIntegrity::verify($signed, sodium_crypto_sign_publickey($pair)));
    }

    public function testAnyChangeBreaksTheProof(): void
    {
        $pair = sodium_crypto_sign_seed_keypair(self::SEED);
        $signed = DataIntegrity::sign(self::sample(), sodium_crypto_sign_secretkey($pair), self::VM, '2026-01-02T03:04:05Z');
        $public = sodium_crypto_sign_publickey($pair);

        $changed = $signed;
        $changed['credentialSubject']['achievement']['name'] = 'Eight';
        $this->assertFalse(DataIntegrity::verify($changed, $public), 'the credential');
        $changed = $signed;
        $changed['proof']['created'] = '2020-01-01T00:00:00Z';
        $this->assertFalse(DataIntegrity::verify($changed, $public), 'the proof options');
        $this->assertFalse(DataIntegrity::verify($signed, sodium_crypto_sign_publickey(sodium_crypto_sign_keypair())), 'another key');
        $changed = $signed;
        $changed['proof']['proofValue'] = 'z0OIl';
        $this->assertFalse(DataIntegrity::verify($changed, $public), 'not base58');
    }

    public function testWhatTheTermTableDoesNotKnowIsNeverSigned(): void
    {
        $unknownTerm = self::sample() + ['evidence' => [['narrative' => 'x']]];
        $otherContext = ['@context' => ['https://www.w3.org/ns/credentials/v2']] + self::sample();
        $badIri = self::sample();
        $badIri['id'] = 'https://lms.example.org/<x>';
        foreach (['unknown term' => $unknownTerm, 'other context' => $otherContext, 'bad IRI' => $badIri] as $label => $doc) {
            try {
                DataIntegrity::canonicalize($doc);
                $this->fail($label . ' was canonicalized');
            } catch (\RuntimeException $e) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testBase58(): void
    {
        $this->assertSame('2NEpo7TZRRrLZSi2U', DataIntegrity::base58('Hello World!'));
        $this->assertSame('1112', DataIntegrity::base58("\0\0\0\x01"));
        $this->assertSame("\0\0\0\x01", DataIntegrity::base58Decode('1112'));
        $bytes = random_bytes(64);
        $this->assertSame($bytes, DataIntegrity::base58Decode(DataIntegrity::base58($bytes)));
    }
}
