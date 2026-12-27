<?php
/*
 * Détection des vols (FlightTracker) : décollage → croisière → atterrissage
 */
use Ffs2\Domain\FlightTracker;

echo "vols\n";

$db = $app->db();
$tracker = new FlightTracker($db);
$userId = (int) $db->fetchValue("SELECT id FROM {users} WHERE callsign = 'Bravo_2'");
$serverId = (int) $db->fetchValue('SELECT id FROM {servers} WHERE is_default = 1');
$db->execute('DELETE FROM {flights} WHERE user_id = :u', ['u' => $userId]);
$db->execute('DELETE FROM {positions} WHERE user_id = :u', ['u' => $userId]);

$point = fn (float $lat, float $lon, int $alt, string $phase, int $ground) => [
    'latitude' => $lat, 'longitude' => $lon, 'heading' => 0, 'altitude' => $alt, 'ground_speed' => 120, 'ias' => 110,
    'squawk' => 7000, 'on_ground' => $ground, 'phase' => $phase, 'aircraft' => 'Cessna 172', 'category' => 'Airplane',
];

$tracker->update($userId, $serverId, 'XPLANE', $point(45.0, 5.0, 800, 'Taxiway', 1));
$tracker->update($userId, $serverId, 'XPLANE', $point(45.01, 5.0, 900, 'Takeoff', 0));
$flight = $db->fetch("SELECT * FROM {flights} WHERE user_id = :u AND status = 'in_progress'", ['u' => $userId]);
check($flight !== null && (float) $flight['dep_latitude'] === 45.0, 'décollage : vol ouvert, départ = dernière position au sol');

for ($i = 1; $i <= 5; $i++) {
    $tracker->update($userId, $serverId, 'XPLANE', $point(45.01 + $i * 0.05, 5.0, 3000 + $i * 500, 'Cruise', 0));
}
$tracker->update($userId, $serverId, 'XPLANE', $point(45.30, 5.0, 900, 'Landing', 1));
$flight = $db->fetch('SELECT * FROM {flights} WHERE id = :id', ['id' => $flight['id']]);
check_equal('completed', $flight['status'], 'atterrissage : vol terminé');
check(abs((float) $flight['distance_nm'] - 18.0) < 1.0, 'distance parcourue ≈ 18 NM (' . round((float) $flight['distance_nm'], 1) . ')');
check_equal(5500, (int) $flight['max_altitude'], 'altitude maximale');
check_equal(45.3, (float) $flight['arr_latitude'], "position d'arrivée");
check((int) $db->fetchValue('SELECT COUNT(*) FROM {track_points} WHERE flight_id = :f', ['f' => $flight['id']]) >= 5, 'trace du vol enregistrée');

// rebond au chargement du simulateur : pas de vol
$tracker->update($userId, $serverId, 'XPLANE', $point(46.0, 6.0, 500, 'Takeoff', 0));
$tracker->update($userId, $serverId, 'XPLANE', $point(46.0, 6.0, 500, 'IDLE', 1));
check_equal(1, (int) $db->fetchValue('SELECT COUNT(*) FROM {flights} WHERE user_id = :u', ['u' => $userId]), 'saut sans déplacement ignoré');

// vol sans nouvelles : interrompu par la purge
$tracker->update($userId, $serverId, 'XPLANE', $point(46.0, 6.0, 2000, 'Climb', 0));
$db->execute("UPDATE {flights} SET updated_at = :old WHERE user_id = :u AND status = 'in_progress'", ['old' => now_utc(-3600), 'u' => $userId]);
$tracker->purge();
check_equal(1, (int) $db->fetchValue("SELECT COUNT(*) FROM {flights} WHERE user_id = :u AND status = 'aborted'", ['u' => $userId]), 'vol abandonné marqué interrompu');

// positions hors vol : simulateur absent (0,0) ou dans les menus de MSFS (tout près de 0,0)
$parse = fn (string $lat, string $lon) => FlightTracker::parse(new SimpleXMLElement("<atc><latitude>$lat</latitude><longitude>$lon</longitude></atc>"), false);
check($parse('0.00000', '0.00000') === null, 'position 0,0 ignorée');
check($parse('0.00041', '0.01397') === null, 'position des menus de MSFS ignorée');
check($parse('0.05000', '9.45000') !== null && $parse('5.60000', '-0.17000') !== null, "positions réelles sur l'équateur ou le méridien 0 acceptées");

// migration 0005 : vols enregistrés avant que ces positions ne soient ignorées
$old = function (array $dep, ?array $arr, array $points) use ($db, $userId, $serverId): int {
    $id = (int) $db->insert('flights', ['user_id' => $userId, 'server_id' => $serverId, 'aircraft' => 'Ancien', 'status' => 'completed',
        'started_at' => now_utc(-7200), 'ended_at' => now_utc(-3600), 'updated_at' => now_utc(-3600), 'distance_nm' => 100,
        'dep_latitude' => $dep[0], 'dep_longitude' => $dep[1], 'arr_latitude' => $arr[0] ?? null, 'arr_longitude' => $arr[1] ?? null]);
    foreach ($points as [$lat, $lon]) {
        $db->insert('track_points', ['user_id' => $userId, 'flight_id' => $id, 'latitude' => $lat, 'longitude' => $lon, 'recorded_at' => now_utc(-5000)]);
    }
    return $id;
};
$menu = [0.0004, 0.014];
$middle = $old([45, 5], [46, 6], [[45, 5], $menu, [46, 6]]);
$badDeparture = $old($menu, [46, 6], [$menu, [45.5, 5.5], [46, 6]]);
$badArrival = $old([45, 5], $menu, [[45, 5], [45.5, 5.5], $menu]);
$noFlight = $old($menu, $menu, [$menu]);
$equator = $old([0.05, 9.45], [5.6, -0.17], [[0.05, 9.45], [5.6, -0.17]]);
$row = fn (int $id) => $db->fetch('SELECT * FROM {flights} WHERE id = :id', ['id' => $id]);
$count = fn (int $id) => (int) $db->fetchValue('SELECT COUNT(*) FROM {track_points} WHERE flight_id = :id', ['id' => $id]);
$before = [$row($middle), $row($equator)];
$db->execute("DELETE FROM {schema_migrations} WHERE version = '0005_null_positions'");
check_equal(['0005_null_positions'], (new \Ffs2\Core\Migrator($db))->migrate(), 'migration 0005 appliquée');
check($count($middle) === 2 && $count($equator) === 2, 'migration 0005 : seuls les points des menus sont retirés');
check_equal($before, [$row($middle), $row($equator)], 'migration 0005 : vols au départ et à l\'arrivée réels inchangés');
$fixed = $row($badDeparture);
check($fixed['status'] === 'completed' && (float) $fixed['dep_latitude'] === 45.5 && (float) $fixed['dep_longitude'] === 5.5, 'migration 0005 : départ = premier point réel');
$fixed = $row($badArrival);
check($fixed['status'] === 'aborted' && $fixed['arr_latitude'] === null && $fixed['arr_longitude'] === null, 'migration 0005 : arrivée dans les menus, vol interrompu');
check($row($noFlight) === null, 'migration 0005 : faux vol supprimé');
$db->execute("DELETE FROM {flights} WHERE aircraft = 'Ancien'");

// pages
$bravo->get('/profile');
check(str_contains($bravo->body, 'Cessna 172') && str_contains($bravo->body, 'terminé'), 'profil : historique des vols');
check_equal(200, $bravo->get('/flights/' . $flight['id'])->status, "détail d'un vol avec sa trace");
check(str_contains($bravo->body, 'data-track="[[45'), 'détail du vol : points de trace transmis à la carte');
check(str_contains((new Browser($base))->get('/')->body, 'Cessna 172'), 'accueil : derniers vols');

// derniers vols de l'accueil : tous les serveurs (privés compris) ou un seul
$privateId = (new \Ffs2\Domain\ServerRepository($db))->create('Vols privés', '', true, null);
$privateFlight = $db->insert('flights', [
    'user_id' => (int) $db->fetchValue("SELECT id FROM {users} WHERE callsign = 'Alpha'"), 'server_id' => $privateId,
    'aircraft' => 'Rafale', 'status' => 'completed', 'started_at' => now_utc(-3600), 'ended_at' => now_utc(-60),
    'updated_at' => now_utc(-60), 'dep_latitude' => 45, 'dep_longitude' => 5,
]);
$visitor = new Browser($base);
check(str_contains($visitor->get('/')->body, 'Rafale'), 'accueil : vol sur serveur privé affiché');
$all = $visitor->get('/api/flights')->body;
check(str_contains($all, 'Rafale') && str_contains($all, 'Cessna 172') && !str_contains($all, '<html'), '/api/flights : tous les serveurs');
$one = $visitor->get('/api/flights?server=' . $privateId)->body;
check(str_contains($one, 'Rafale') && !str_contains($one, 'Cessna 172'), '/api/flights : serveur privé seul');
$one = $visitor->get('/api/flights?server=' . $serverId)->body;
check(!str_contains($one, 'Rafale') && str_contains($one, 'Cessna 172'), '/api/flights : serveur public seul');
check(str_contains($visitor->get('/api/flights?server=999999')->body, 'Aucun vol'), '/api/flights : serveur sans vol');
check(!str_contains($all, '/flights/' . $privateFlight . '"'), 'vol privé : pas de lien vers la trace pour un visiteur');
check_equal(404, $visitor->get('/flights/' . $privateFlight)->status, 'vol privé : trace toujours réservée aux membres');
check(str_contains($alpha->get('/api/flights')->body, '/flights/' . $privateFlight . '"'), 'vol privé : lien présent pour son pilote');
