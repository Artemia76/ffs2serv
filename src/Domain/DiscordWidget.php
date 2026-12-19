<?php
declare(strict_types=1);

namespace Ffs2\Domain;

/**
 * Membres en ligne du serveur Discord, lus dans le widget public du serveur (aucun jeton nécessaire) et gardés
 * en cache dans storage/cache. Le widget doit être activé : Paramètres du serveur Discord › Widget.
 * Les avatars ne sont pas transmis : les afficher enverrait l'adresse IP des visiteurs à Discord.
 */
final class DiscordWidget
{
    public const TTL = 60;
    /** au-delà, une liste que Discord ne confirme plus n'est plus affichée */
    private const STALE_MAX = 600;
    private const STATUSES = ['online', 'idle', 'dnd'];

    public function __construct(private string $cacheDir, private string $guildId, private string $apiBase = 'https://discord.com/api')
    {
    }

    public static function validId(string $id): bool
    {
        return preg_match('/^\d{17,20}$/', $id) === 1;
    }

    public static function validInvite(string $url): bool
    {
        return preg_match('#^https://(discord\.gg|discord\.com/invite)/[A-Za-z0-9-]{2,64}$#', $url) === 1;
    }

    /** @return ?array{online: int, members: array} null : widget désactivé, non configuré ou Discord injoignable */
    public function online(): ?array
    {
        if (!self::validId($this->guildId)) {
            return null;
        }
        $cache = $this->readCache();
        if ($cache === null || $cache['checked_at'] + self::TTL < time()) {
            $cache = $this->fetch($cache);
        }
        return $cache['fetched_at'] + self::STALE_MAX >= time() ? $cache['widget'] : null;
    }

    /** Ne garde du widget que ce qui est affiché : nom, statut, salon vocal, activité */
    public static function normalize(array $widget): array
    {
        $channels = array_column($widget['channels'] ?? [], 'name', 'id');
        $members = [];
        foreach ($widget['members'] ?? [] as $member) {
            $status = (string) ($member['status'] ?? '');
            $members[] = [
                'name' => mb_substr((string) ($member['username'] ?? ''), 0, 64),
                'status' => in_array($status, self::STATUSES, true) ? $status : 'online',
                'voice' => isset($member['channel_id']) ? ($channels[$member['channel_id']] ?? null) : null,
                'activity' => isset($member['game']['name']) ? mb_substr((string) $member['game']['name'], 0, 100) : null,
            ];
        }
        // en vocal d'abord, puis par ordre alphabétique
        usort($members, static fn (array $a, array $b) => [$a['voice'] === null, mb_strtolower($a['name'])] <=> [$b['voice'] === null, mb_strtolower($b['name'])]);
        // Discord limite la liste à 100 membres, presence_count donne le total
        return ['online' => max((int) ($widget['presence_count'] ?? 0), count($members)), 'members' => $members];
    }

    private function fetch(?array $cache): array
    {
        $context = stream_context_create(['http' => [
            'method' => 'GET', 'header' => "User-Agent: ffs2serv\r\nAccept: application/json", 'timeout' => 4, 'ignore_errors' => true,
        ]]);
        $body = @file_get_contents($this->apiBase . '/guilds/' . $this->guildId . '/widget.json', false, $context);
        $headers = function_exists('http_get_last_response_headers') ? (http_get_last_response_headers() ?? []) : ($http_response_header ?? []);
        $status = preg_match('#^HTTP/\S+\s+(\d{3})#', (string) ($headers[0] ?? ''), $m) ? (int) $m[1] : 0;

        $now = time();
        if ($status === 200 && is_array($widget = json_decode((string) $body, true))) {
            $cache = ['checked_at' => $now, 'fetched_at' => $now, 'widget' => self::normalize($widget)];
        } elseif ($status === 403 || $status === 404) {
            // réponse définitive (widget désactivé, serveur inconnu) : l'ancienne liste ne doit plus servir
            $cache = ['checked_at' => $now, 'fetched_at' => $now, 'widget' => null];
        } else {
            error_log("FFS2play : widget Discord illisible (HTTP $status)");
            $cache = ['checked_at' => $now] + ($cache ?? ['fetched_at' => $now, 'widget' => null]);
        }
        $this->writeCache($cache);
        return $cache;
    }

    private function cacheFile(): string
    {
        return $this->cacheDir . '/discord-' . $this->guildId . '.json';
    }

    private function readCache(): ?array
    {
        $data = json_decode((string) @file_get_contents($this->cacheFile()), true);
        return is_array($data) && isset($data['checked_at'], $data['fetched_at']) && array_key_exists('widget', $data) ? $data : null;
    }

    private function writeCache(array $cache): void
    {
        if (!is_dir($this->cacheDir) && !@mkdir($this->cacheDir, 0750, true) && !is_dir($this->cacheDir)) {
            error_log('FFS2play : dossier de cache impossible à créer : ' . $this->cacheDir);
            return;
        }
        $tmp = $this->cacheFile() . '.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, json_encode($cache, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) !== false) {
            rename($tmp, $this->cacheFile());
        }
    }
}
