<?php
/*
 * Membres en ligne sur Discord : lecture du widget, cache, API et réglages (aucun accès réseau).
 */
use Ffs2\Domain\DiscordWidget;

echo "discord\n";

$widget = DiscordWidget::normalize([
    'presence_count' => 5,
    'channels' => [['id' => '10', 'name' => 'Tour de contrôle']],
    'members' => [
        ['username' => 'zoe', 'status' => 'idle', 'avatar_url' => 'https://cdn.discordapp.com/x'],
        ['username' => 'Bob', 'status' => 'inconnu', 'game' => ['name' => 'X-Plane 12']],
        ['username' => 'yann', 'status' => 'dnd', 'channel_id' => '10'],
    ],
]);
check_equal(['yann', 'Bob', 'zoe'], array_column($widget['members'], 'name'), 'widget : vocal d\'abord, puis alphabétique');
check_equal(['name' => 'yann', 'status' => 'dnd', 'voice' => 'Tour de contrôle', 'activity' => null], $widget['members'][0], 'widget : champs gardés, sans avatar');
check_equal(['online', 'X-Plane 12'], [$widget['members'][1]['status'], $widget['members'][1]['activity']], 'widget : statut inconnu, activité');
check_equal(5, $widget['online'], 'widget : total annoncé par Discord');
check_equal(['online' => 0, 'members' => []], DiscordWidget::normalize([]), 'widget vide');

check(DiscordWidget::validInvite('https://discord.gg/ZpfUVh9MHn') && !DiscordWidget::validInvite('https://example.org/x')
    && !DiscordWidget::validInvite('javascript:alert(1)'), 'invitation : liens Discord seulement');
check(!DiscordWidget::validId('../x') && !DiscordWidget::validId(''), 'identifiant de serveur invalide refusé');

$guild = '123456789012345678';
$file = $storage . "/cache/discord-$guild.json";
@mkdir(dirname($file), 0750, true);
$cache = static fn (int $checked, int $fetched, ?array $data) => file_put_contents($file, json_encode(['checked_at' => time() - $checked, 'fetched_at' => time() - $fetched, 'widget' => $data]));
$offline = new DiscordWidget($storage . '/cache', $guild, 'http://127.0.0.1:9');
check_equal(null, $offline->online(), 'cache : Discord injoignable sans cache');
$cache(120, 120, $widget);
check_equal(5, $offline->online()['online'] ?? null, 'cache : périmé mais servi si Discord ne répond pas');
$cache(120, 3600, $widget);
check_equal(null, $offline->online(), 'cache : liste trop ancienne abandonnée');
check_equal(null, (new DiscordWidget($storage . '/cache', '', 'http://127.0.0.1:9'))->online(), 'non configuré');

// API et pages, sur un cache à jour : le serveur de test ne doit pas appeler Discord
$app->settings()->save(['discord_guild_id' => $guild]);
$cache(0, 0, $widget);
$page = (new Browser($base))->get('/api/discord');
$body = json_decode($page->body, true);
check($page->status === 200 && $body['available'] === true && count($body['members']) === 3, 'api : membres en ligne');
$cache(0, 0, null);
$body = json_decode((new Browser($base))->get('/api/discord')->body, true);
check($body['available'] === false && $body['members'] === [], 'api : widget désactivé');
$page = (new Browser($base))->get('/');
check(str_contains($page->body, 'id="discord"') && substr_count($page->body, 'https://discord.gg/ZpfUVh9MHn') === 2, 'accueil : bloc Discord et lien du pied de page');
$app->settings()->save(['discord_guild_id' => '', 'discord_invite' => '']);
$page = (new Browser($base))->get('/');
check(!str_contains(strtolower($page->body), 'id="discord"') && !str_contains($page->body, 'discord.gg'), 'accueil : masqué si les réglages sont vides');
