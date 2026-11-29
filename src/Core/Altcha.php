<?php
declare(strict_types=1);

namespace Ffs2\Core;

/**
 * Défi anti-robot ALTCHA (preuve de travail, https://altcha.org), format « v1 » accepté par le widget :
 * le navigateur cherche le nombre N tel que sha256(sel . N) = challenge, N ≤ maxnumber.
 * Le serveur ne garde rien à la création : le défi est signé (HMAC) et son sel porte l'expiration.
 * Une solution ne sert qu'une fois (table altcha_used).
 */
final class Altcha
{
    public const DEFAULT_MAX_NUMBER = 100000;
    public const LIFETIME = 1800;   // 30 min pour remplir le formulaire

    public function __construct(
        private Database $db,
        private string $hmacKey,
        private int $maxNumber = self::DEFAULT_MAX_NUMBER
    ) {
    }

    /** @return array{algorithm: string, challenge: string, maxnumber: int, salt: string, signature: string} */
    public function createChallenge(): array
    {
        $salt = bin2hex(random_bytes(12)) . '?expires=' . (time() + self::LIFETIME);
        $challenge = hash('sha256', $salt . random_int(0, $this->maxNumber));
        return [
            'algorithm' => 'SHA-256',
            'challenge' => $challenge,
            'maxnumber' => $this->maxNumber,
            'salt' => $salt,
            'signature' => hash_hmac('sha256', $challenge, $this->hmacKey),
        ];
    }

    /** Vérifie la solution envoyée par le widget (JSON en base64) et la consomme */
    public function verify(string $payload): bool
    {
        $data = json_decode((string) base64_decode($payload, true), true);
        if (!is_array($data)
            || ($data['algorithm'] ?? null) !== 'SHA-256'
            || !is_string($data['challenge'] ?? null) || !is_string($data['salt'] ?? null)
            || !is_string($data['signature'] ?? null) || !is_int($data['number'] ?? null)
            || $data['number'] < 0 || $data['number'] > $this->maxNumber || strlen($data['salt']) > 100) {
            return false;
        }
        $query = [];
        $parts = explode('?', $data['salt'], 2);
        if (isset($parts[1])) {
            parse_str($parts[1], $query);
        }
        $expires = (int) ($query['expires'] ?? 0);
        if ($expires < time()) {
            return false;
        }
        if (!hash_equals(hash('sha256', $data['salt'] . $data['number']), $data['challenge'])
            || !hash_equals(hash_hmac('sha256', $data['challenge'], $this->hmacKey), $data['signature'])) {
            return false;
        }
        return $this->consume($data['signature'], $expires);
    }

    /** Usage unique : false si la solution a déjà servi */
    private function consume(string $signature, int $expires): bool
    {
        // nettoyage opportuniste des défis expirés
        if (random_int(1, 20) === 1) {
            $this->db->execute('DELETE FROM {altcha_used} WHERE expires_at < :now', ['now' => now_utc()]);
        }
        try {
            $this->db->insert('altcha_used', ['signature' => $signature, 'expires_at' => gmdate('Y-m-d H:i:s', $expires)]);
        } catch (\PDOException $e) {
            // doublon de clé primaire : solution rejouée ; toute autre erreur remonte
            if ($e->getCode() === '23000') {
                return false;
            }
            throw $e;
        }
        return true;
    }
}
