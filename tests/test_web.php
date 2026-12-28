<?php
/*
 * Pages web : inscription, validation d'e-mail, connexion, profil, serveurs, équipes, administration
 */
use Ffs2\Auth\AuthService;

echo "web\n";

/** Inscrit et valide un pilote, retourne son navigateur connecté */
function register_pilot(string $base, string $storage, string $callsign, string $password): Browser
{
    $browser = new Browser($base);
    $browser->get('/register');
    $browser->post('/register', ['callsign' => $callsign, 'email' => strtolower($callsign) . '@example.org',
        'password' => $password, 'password_confirmation' => $password, 'altcha' => altcha_payload($base)]);
    if (preg_match('#/verify\?token=([0-9a-f]{64})#', last_mail($storage, strtolower($callsign) . '@example.org'), $m)) {
        $browser->get('/verify?token=' . $m[1]);
    }
    return $browser;
}

$home = (new Browser($base))->get('/');
check_equal(200, $home->status, 'accueil');
check(str_contains($home->body, 'Pilotes en direct') && str_contains($home->body, 'Portail de test'), 'accueil : titre et nom du site');
$invite = strpos($home->body, 'Rejoignez les pilotes');
$mapAt = strpos($home->body, 'id="live-map"');
$listAt = strpos($home->body, 'id="live-table"');
check($invite !== false && $invite < $mapAt && $mapAt < $listAt, 'accueil : invitation, puis carte, puis liste des pilotes');
check(str_contains($home->body, 'assets/img/favicon-96.png"') && str_contains($home->body, 'assets/img/favicon.svg"'), 'icône du site : adresses fixes, sans version');
check(str_starts_with((new Browser($base))->get('/favicon.ico')->body, "\0\0\1\0"), 'icône du site : /favicon.ico');

$live = json_decode((new Browser($base))->get('/api/live')->body, true);
check(is_array($live) && $live['servers'][0]['name'] === 'Public' && $live['pilots'] === [], '/api/live : serveur public, aucun pilote');

// inscription
$alpha = new Browser($base);
$alpha->get('/register');
check(str_contains($alpha->body, '<altcha-widget') && str_contains($alpha->body, 'js/altcha.js'), 'inscription : widget ALTCHA présent');
$alpha->post('/register', ['callsign' => '1nvalide', 'email' => 'x@example.org', 'password' => 'password1', 'password_confirmation' => 'password1', 'altcha' => altcha_payload($base)]);
check(str_contains($alpha->body, "L&#039;indicatif doit"), 'inscription : indicatif invalide refusé');
$alpha->post('/register', ['callsign' => 'Alpha', 'email' => 'alpha@example.org', 'password' => 'alpha-password', 'password_confirmation' => 'alpha-password']);
check(str_contains($alpha->body, 'vérification anti-robot a échoué') && $app->users()->findByCallsign('Alpha') === null, 'inscription : refusée sans défi ALTCHA résolu');
$alpha->post('/register', ['callsign' => 'Alpha', 'email' => 'alpha@example.org', 'password' => 'alpha-password', 'password_confirmation' => 'alpha-password', 'altcha' => altcha_payload($base)]);
check_equal(303, $alpha->status, 'inscription : compte créé');
$mail = last_mail($storage, 'alpha@example.org');
check(str_contains($mail, 'alpha@example.org') && preg_match('#/verify\?token=([0-9a-f]{64})#', $mail, $token) === 1, 'inscription : e-mail de validation envoyé');

$alpha->get('/login');
$alpha->post('/login', ['login' => 'Alpha', 'password' => 'alpha-password']);
check(str_contains($alpha->body, 'pas encore activé'), 'connexion refusée avant validation');

$alpha->get('/register');
$alpha->post('/register', ['callsign' => 'alpha', 'email' => 'other@example.org', 'password' => 'alpha-password', 'password_confirmation' => 'alpha-password', 'altcha' => altcha_payload($base)]);
check(str_contains($alpha->body, 'déjà utilisé'), 'inscription : indicatif unique sans tenir compte de la casse');

$alpha->get('/verify?token=' . $token[1]);
check_equal(303, $alpha->status, 'validation e-mail : redirection');
$alpha->follow();
check(str_contains($alpha->body, 'Connecter ffs2play') && str_contains($alpha->body, $base), 'profil : aide de connexion ffs2play avec l\'URL du site');
check_equal(303, (new Browser($base))->get('/verify?token=' . $token[1])->status, 'lien de validation à usage unique');
$alpha->get('/');
check(str_contains($alpha->body, 'id="live-map"') && !str_contains($alpha->body, 'Rejoignez les pilotes'), 'accueil : pas d\'invitation pour un pilote connecté');

// CSRF
$alpha->get('/profile');
$alpha->post('/profile/password', ['_csrf' => 'faux', 'current_password' => 'alpha-password', 'password' => 'x', 'password_confirmation' => 'x']);
check_equal(419, $alpha->status, 'CSRF : formulaire sans jeton valide refusé');

// limitation des essais de connexion
$attacker = new Browser($base, '127.0.0.3');
for ($i = 0; $i < 5; $i++) {
    $attacker->get('/login');
    $attacker->post('/login', ['login' => 'Admin', 'password' => 'mauvais']);
}
$attacker->get('/login');
$attacker->post('/login', ['login' => 'Admin', 'password' => 'admin-password']);
check(str_contains($attacker->body, 'Trop de tentatives'), 'limitation des essais de connexion');
$app->db()->execute('DELETE FROM {login_attempts}');

// second pilote, pilote suspendu
$bravo = register_pilot($base, $storage, 'Bravo_2', 'bravo-password');
check(str_contains($bravo->get('/profile')->body, 'Bravo_2'), 'second pilote inscrit et connecté');
$charlie = register_pilot($base, $storage, 'Charlie', 'charlie-password');

// limitation des inscriptions par adresse IP
$farm = new Browser($base, '127.0.0.4');
for ($i = 1; $i <= 6; $i++) {
    $farm->get('/register');
    $farm->post('/register', ['callsign' => "Farm$i", 'email' => "farm$i@example.org", 'password' => 'farm-password', 'password_confirmation' => 'farm-password', 'altcha' => altcha_payload($base, '127.0.0.4')]);
}
check(str_contains($farm->body, "Trop d&#039;inscriptions"), 'inscription : 6e compte depuis la même IP refusé');
check_equal(5, (int) $app->db()->fetchValue("SELECT COUNT(*) FROM {users} WHERE callsign LIKE 'Farm%'"), 'inscription : 5 comptes créés au plus par IP');
$app->db()->execute("DELETE FROM {users} WHERE callsign LIKE 'Farm%'");
$app->db()->execute('DELETE FROM {login_attempts}');

// champ piège et délai minimal : rejet silencieux (réponse identique à un succès, aucun compte)
$robot = new Browser($base);
$robot->get('/register');
check(str_contains($robot->body, 'name="website"'), 'inscription : champ piège présent');
$robot->post('/register', ['callsign' => 'Robot1', 'email' => 'robot1@example.org', 'password' => 'robot-password',
    'password_confirmation' => 'robot-password', 'website' => 'http://spam.example']);
check($robot->status === 303 && $app->users()->findByCallsign('Robot1') === null, 'inscription : champ piège rempli, aucun compte créé');
set_anti_bot(['min_seconds' => 30]);
$robot->get('/register');
$robot->post('/register', ['callsign' => 'Robot2', 'email' => 'robot2@example.org', 'password' => 'robot-password', 'password_confirmation' => 'robot-password']);
check($robot->status === 303 && $app->users()->findByCallsign('Robot2') === null, 'inscription : formulaire envoyé trop vite, aucun compte créé');
set_anti_bot(['min_seconds' => 0]);
$app->db()->execute('DELETE FROM {login_attempts}');

// défi ALTCHA : signature, expiration, usage unique, réglage
$payload = altcha_payload($base);
check($app->altcha()->verify($payload), 'ALTCHA : solution valide acceptée');
check(!$app->altcha()->verify($payload), 'ALTCHA : solution rejouée refusée');
$solved = json_decode(base64_decode(altcha_payload($base)), true);
check(!$app->altcha()->verify(base64_encode(json_encode(['number' => $solved['number'] + 1] + $solved))), 'ALTCHA : mauvais nombre refusé');
$forged = ['salt' => 'abc?expires=' . (time() + 600), 'number' => 7];
$forged += ['algorithm' => 'SHA-256', 'challenge' => hash('sha256', 'abc?expires=' . (time() + 600) . '7'), 'signature' => str_repeat('0', 64)];
check(!$app->altcha()->verify(base64_encode(json_encode($forged))), 'ALTCHA : défi non signé par le portail refusé');
$key = hash_hmac('sha256', 'altcha', $app->appKey(), true);
$expired = ['algorithm' => 'SHA-256', 'salt' => 'abc?expires=' . (time() - 1), 'number' => 3];
$expired['challenge'] = hash('sha256', $expired['salt'] . '3');
$expired['signature'] = hash_hmac('sha256', $expired['challenge'], $key);
check(!$app->altcha()->verify(base64_encode(json_encode($expired))), 'ALTCHA : défi expiré refusé');
check(!$app->altcha()->verify('pas du base64 !'), 'ALTCHA : charge utile illisible refusée');
$app->settings()->save(['registration_captcha' => '0']);
$nocaptcha = new Browser($base);
$nocaptcha->get('/register');
check(!str_contains($nocaptcha->body, '<altcha-widget'), 'ALTCHA désactivé dans les réglages : pas de widget');
$nocaptcha->post('/register', ['callsign' => 'Delta', 'email' => 'delta@example.org', 'password' => 'delta-password', 'password_confirmation' => 'delta-password']);
check($app->users()->findByCallsign('Delta') !== null, 'ALTCHA désactivé : inscription sans défi');
$app->db()->execute("DELETE FROM {users} WHERE callsign = 'Delta'");
$app->settings()->save(['registration_captcha' => '1']);

// adresses e-mail jetables et domaines sans courrier
check(AuthService::isDisposableDomain('mailinator.com') && AuthService::isDisposableDomain('x.mailinator.com'), 'e-mail jetable : domaine et sous-domaine reconnus');
check(!AuthService::isDisposableDomain('gmail.com') && !AuthService::isDisposableDomain('com'), 'e-mail jetable : domaine courant accepté');
$jetable = new Browser($base);
$jetable->get('/register');
$jetable->post('/register', ['callsign' => 'Echo', 'email' => 'echo@mailinator.com', 'password' => 'echo-password', 'password_confirmation' => 'echo-password', 'altcha' => altcha_payload($base)]);
check(str_contains($jetable->body, 'jetables ne sont pas acceptées'), 'inscription : adresse jetable refusée');
set_anti_bot(['check_dns' => true]);
$jetable->post('/register', ['callsign' => 'Echo', 'email' => 'echo@domaine-inexistant.invalid', 'password' => 'echo-password', 'password_confirmation' => 'echo-password', 'altcha' => altcha_payload($base)]);
check(str_contains($jetable->body, 'ne reçoit pas de courrier'), 'inscription : domaine sans courrier refusé');
set_anti_bot(['check_dns' => false]);
check_equal(null, $app->users()->findByCallsign('Echo'), 'inscription : aucun compte pour les adresses refusées');

// purge des comptes jamais validés : au-delà de 48 h et sans lien de validation encore valable
$oldId = $app->users()->create('Vieux', 'vieux@example.org', 'vieux-password');
$resentId = $app->users()->create('Relance', 'relance@example.org', 'relance-password');
$recentId = $app->users()->create('Recent', 'recent@example.org', 'recent-password');
$app->users()->update($oldId, ['created_at' => now_utc(-3 * 86400)]);
$app->users()->update($resentId, ['created_at' => now_utc(-3 * 86400)]);
(new Ffs2\Auth\TokenRepository($app->db()))->create($resentId, 'verify_email', 3600);
$purge = new Browser($base);
$purge->get('/register');
$purge->post('/register', ['callsign' => 'Vieux', 'email' => 'vieux2@example.org', 'password' => 'vieux-password', 'password_confirmation' => 'vieux-password', 'altcha' => altcha_payload($base)]);
$reused = $app->users()->findByCallsign('Vieux');
check($reused !== null && (int) $reused['id'] !== $oldId && $reused['email'] === 'vieux2@example.org', 'purge : compte non validé de plus de 48 h supprimé, indicatif réutilisable');
check($app->users()->find($resentId) !== null, 'purge : compte avec un lien de validation récent conservé');
check($app->users()->find($recentId) !== null, 'purge : compte récent conservé');
$app->db()->execute("DELETE FROM {users} WHERE callsign IN ('Vieux', 'Relance', 'Recent')");

// administration
check_equal(403, $alpha->get('/admin')->status, 'administration refusée à un pilote');
$admin = new Browser($base);
$admin->get('/login');
$admin->post('/login', ['login' => 'admin@example.org', 'password' => 'admin-password']);
check_equal(200, $admin->get('/admin')->status, "administration accessible à l'admin (connexion par e-mail)");
$charlieId = (int) $app->db()->fetchValue("SELECT id FROM {users} WHERE callsign = 'Charlie'");
$admin->get('/admin/users');

// déblocage d'un membre après trop d'échecs (ffs2play, site par indicatif, site par e-mail)
check(!str_contains($admin->body, 'value="unblock"'), 'admin : pas de bouton Débloquer sans blocage');
$charlieEmail = $app->users()->find((int) $charlieId)['email'];
$limiter = $app->limiter();
foreach ([['client', 'Charlie'], ['web', 'Charlie'], ['web', $charlieEmail], ['client', 'Bravo_2']] as [$scope, $login]) {
    for ($i = 0; $i < 5; $i++) {
        $limiter->hit($scope, "127.0.1.$i", $login);
    }
}
check($limiter->tooManyAttempts('client', '127.0.0.9', 'Charlie'), 'ffs2play : indicatif bloqué après 5 échecs');
$admin->get('/admin/users?q=Charlie');
check(str_contains($admin->body, 'value="unblock"') && str_contains($admin->body, 'connexion bloquée'), 'admin : membre bloqué signalé');
$alpha->get('/profile');
$alpha->post('/admin/users/' . $charlieId, ['action' => 'unblock']);
check($limiter->tooManyAttempts('client', '127.0.0.9', 'Charlie'), 'déblocage refusé à un pilote');
$admin->get('/admin/users?q=Charlie');
$admin->post('/admin/users/' . $charlieId, ['action' => 'unblock']);
check(!$limiter->tooManyAttempts('client', '127.0.0.9', 'Charlie') && !$limiter->tooManyAttempts('web', '127.0.0.9', 'Charlie')
    && !$limiter->tooManyAttempts('web', '127.0.0.9', $charlieEmail), 'admin : membre débloqué (ffs2play et site)');
check($limiter->tooManyAttempts('client', '127.0.0.9', 'Bravo_2'), 'admin : les autres membres restent bloqués');
check(!str_contains($admin->get('/admin/users?q=Charlie')->body, 'value="unblock"'), 'admin : bouton Débloquer retiré après déblocage');
$app->db()->execute('DELETE FROM {login_attempts}');
$admin->get('/admin/users');

$admin->post('/admin/users/' . $charlieId, ['action' => 'ban']);
check_equal('banned', $app->db()->fetchValue('SELECT status FROM {users} WHERE id = :id', ['id' => $charlieId]), 'admin : suspension d\'un compte');
check_equal(303, $charlie->get('/profile')->status, 'un compte suspendu perd sa session');

// serveurs privés
$alpha->get('/servers');
$alpha->post('/servers', ['name' => 'Escadrille', 'description' => 'Serveur privé de test', 'is_private' => '1']);
check_equal(303, $alpha->status, 'création d\'un serveur privé');
$serverId = (int) $app->db()->fetchValue("SELECT id FROM {servers} WHERE name = 'Escadrille'");
$bravo->get('/profile');
$bravo->post('/profile/server', ['server_id' => $serverId]);
$bravo->follow();
check(str_contains($bravo->body, "pas accès à ce serveur"), 'serveur privé refusé à un non-membre');
$bravo->get('/servers/' . $serverId);
$bravo->post('/servers/' . $serverId . '/join');
$bravoId = (int) $app->db()->fetchValue("SELECT id FROM {users} WHERE callsign = 'Bravo_2'");
$alpha->get('/servers/' . $serverId);
check(str_contains($alpha->body, 'demande en attente'), 'demande d\'adhésion visible du propriétaire');
$alpha->post('/servers/' . $serverId . '/members', ['user_id' => $bravoId, 'action' => 'approve']);
$bravo->get('/profile');
$bravo->post('/profile/server', ['server_id' => $serverId]);
check_equal($serverId, (int) $app->db()->fetchValue('SELECT preferred_server_id FROM {users} WHERE id = :id', ['id' => $bravoId]), 'membre accepté : serveur privé sélectionné');
$bravo->get('/servers/' . $serverId);
$bravo->post('/servers/' . $serverId . '/edit', ['name' => 'Piraté']);
check_equal(403, $bravo->status, 'un simple membre ne peut pas modifier le serveur');
$bravo->get('/profile');
$bravo->post('/profile/server', ['server_id' => $app->db()->fetchValue('SELECT id FROM {servers} WHERE is_default = 1')]);

// équipes
$alpha->get('/teams');
$alpha->post('/teams', ['name' => 'Patrouille']);
$teamId = (int) $app->db()->fetchValue("SELECT id FROM {teams} WHERE name = 'Patrouille'");
check($teamId > 0, 'création d\'une équipe');
$bravo->get('/teams/' . $teamId);
$bravo->post('/teams/' . $teamId . '/join');
$alpha->get('/teams/' . $teamId);
$alpha->post('/teams/' . $teamId . '/manage', ['user_id' => $bravoId, 'action' => 'accept']);
check_equal($teamId, (int) $app->db()->fetchValue('SELECT team_id FROM {users} WHERE id = :id', ['id' => $bravoId]), "le chef accepte l'équipier");
$bravo->get('/teams/' . $teamId);
$bravo->post('/teams/' . $teamId . '/manage', ['user_id' => $bravoId, 'action' => 'dissolve']);
check_equal(403, $bravo->status, "un équipier ne peut pas dissoudre l'équipe");

// mot de passe oublié
$forgot = new Browser($base);
$forgot->get('/forgot');
$forgot->post('/forgot', ['email' => 'alpha@example.org']);
check(preg_match('#/reset\?token=([0-9a-f]{64})#', last_mail($storage, 'alpha@example.org'), $reset) === 1, 'mot de passe oublié : lien envoyé');
$forgot->get('/reset?token=' . $reset[1]);
$forgot->post('/reset', ['token' => $reset[1], 'password' => 'alpha-new-password', 'password_confirmation' => 'alpha-new-password']);
$forgot->follow();
$forgot->post('/login', ['login' => 'Alpha', 'password' => 'alpha-new-password']);
check_equal(303, $forgot->status, 'connexion avec le nouveau mot de passe');

// profils publics
check_equal(200, (new Browser($base))->get('/pilots/Alpha')->status, 'profil public');
check_equal(404, (new Browser($base))->get('/pilots/Inconnu')->status, 'profil inexistant : 404');

// référencement : une adresse de référence par page publique, le reste exclu des moteurs de recherche
$canonical = function (string $path) use ($base): string {
    $body = (new Browser($base))->get($path)->body;
    $url = preg_match('/<link rel="canonical" href="([^"]+)">/', $body, $m) ? $m[1] : '';
    return $url . (str_contains($body, '<meta name="robots" content="noindex">') ? ' noindex' : '');
};
// page des téléchargements : cache à jour et vide, pour que le serveur de test n'appelle pas GitHub
foreach (['ffs2play', 'xffs2play'] as $name) {
    \Ffs2\Core\PrivateFile::write("$storage/cache/releases-$name.json", json_encode(['checked_at' => time(), 'fetched_at' => time(), 'releases' => []]));
}
foreach (['/' => '/', '/index.php' => '/', '/index.php/' => '/', '/servers' => '/servers', '/servers/' => '/servers',
    '/index.php/servers' => '/servers', '/servers/1' => '/servers/1', '/servers/01' => '/servers/1', '/teams' => '/teams',
    '/teams/' . $teamId => '/teams/' . $teamId, '/telechargements' => '/telechargements',
    '/pilots/aLPHA' => '/pilots/Alpha'] as $path => $reference) {
    check_equal($base . $reference, $canonical($path), "adresse de référence de $path");
}
foreach (['/login', '/register', '/forgot', '/verify/resend', '/pilots/Inconnu'] as $path) {
    check_equal(' noindex', $canonical($path), "$path : noindex");
}
check_equal("User-agent: *\nDisallow:\n\nSitemap: $base/sitemap.xml\n", (new Browser($base))->get('/robots.txt')->body, '/robots.txt');
$sitemap = simplexml_load_string((new Browser($base))->get('/sitemap.xml')->body);
$locations = [];
foreach ($sitemap->url as $entry) {
    $locations[] = (string) $entry->loc;
}
check_equal([$base . '/', "$base/servers", "$base/teams", "$base/telechargements"], $locations, '/sitemap.xml : pages principales');
foreach ($locations as $location) {
    check_equal($location, $canonical(substr($location, strlen($base))), "plan du site : $location est une adresse de référence");
}
check_equal(404, (new Browser($base))->get('/pilots/Charlie')->status, 'profil d\'un compte suspendu masqué');

// HEAD : même statut que GET, sans contenu ; jamais sur un lien à usage unique
$head = function (string $path) use ($base): array {
    $body = file_get_contents($base . $path, false, stream_context_create(['http' => [
        'method' => 'HEAD', 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 20]]));
    return [(int) explode(' ', $http_response_header[0])[1], $body];
};
foreach (['/' => 200, '/servers' => 200, '/sitemap.xml' => 200, '/robots.txt' => 200, '/api/live' => 200, '/profile' => 303,
    '/pilots/Inconnu' => 404, '/nope' => 404, '/logout' => 405, '/verify?token=x' => 405] as $path => $status) {
    check_equal([$status, ''], $head($path), "HEAD $path : $status");
}

// HTTPS : second serveur dont base_url est en https (celui des autres tests n'en a pas et reste en HTTP)
$httpsConfig = $work . '/https/config.php';
\Ffs2\Core\Config::write($httpsConfig, array_merge(require \Ffs2\Core\Config::path(),
    ['base_url' => 'https://portail.example.org', 'paths' => ['keys' => $app->config()->keysDir(), 'storage' => $storage]]));
$httpsPort = $port + 2000;
$httpsServer = proc_open([PHP_BINARY, '-S', "127.0.0.1:$httpsPort", '-t', $root . '/public', $root . '/public/index.php'],
    [0 => ['pipe', 'r'], 1 => ['file', $work . '/server.log', 'a'], 2 => ['file', $work . '/server.log', 'a']],
    $httpsPipes, $root, array_merge(getenv(), ['FFS2_CONFIG' => $httpsConfig]));
try {
    for ($i = 0; $i < 50 && @fsockopen('127.0.0.1', $httpsPort) === false; $i++) {
        usleep(100000);
    }
    /** statut et destination d'une requête, avec d'éventuels en-têtes de proxy */
    $visit = function (string $path, array $headers = [], string $method = 'GET') use ($httpsPort): string {
        file_get_contents("http://127.0.0.1:$httpsPort$path", false, stream_context_create(['http' => [
            'method' => $method, 'header' => $headers, 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 20]]));
        $location = preg_grep('/^Location:/i', $http_response_header) ?: [''];
        return trim(explode(' ', $http_response_header[0])[1] . ' ' . substr(reset($location), 10));
    };
    foreach (['/', '/index.php/login', '/index.php/profile', '/servers?a=1&b=2', '//evil.example/x'] as $path) {
        check_equal("301 https://portail.example.org$path", $visit($path), "HTTP redirigé vers HTTPS : $path");
    }
    foreach (['/api/live', '/index.php/api/live', '/action.php'] as $path) {
        check_equal('200', $visit($path), "clients ffs2play : $path reste en HTTP");
    }
    check_equal('200', $visit('/action.php', ['Content-Type: text/xml'], 'POST'), 'clients ffs2play : envoi vers action.php non redirigé');
    check_equal('200', $visit('/login', ['X-Forwarded-Proto: https']), 'déjà en HTTPS : pas de boucle');
    check_equal('200', $visit('/login', ['X-Forwarded-For: 192.0.2.1']), 'proxy sans protocole annoncé : pas de boucle');
    check(str_starts_with($visit('/login', ['X-Forwarded-For: 192.0.2.1', 'X-Forwarded-Proto: http']), '301 '), 'proxy annonçant HTTP : redirigé');
} finally {
    proc_terminate($httpsServer);
    proc_close($httpsServer);
}

$pilots = ['Alpha' => 'alpha-new-password', 'Bravo_2' => 'bravo-password', 'Charlie' => 'charlie-password'];
