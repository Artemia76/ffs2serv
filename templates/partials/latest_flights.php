<?php
/** Derniers vols de l'accueil : rendu avec la page, puis relu par live.js (GET /api/flights) */
/** @var array $latest */ /** @var int[] $visible serveurs dont le visiteur peut ouvrir les vols */ /** @var ?array $user */
?>
<table class="table">
    <thead><tr><th>Pilote</th><th>Appareil</th><th>Arrivée</th><th>Durée</th><th>Distance</th><th>Serveur</th></tr></thead>
    <tbody>
    <?php if (!$latest): ?>
        <tr><td colspan="6" class="muted">Aucun vol terminé pour le moment.</td></tr>
    <?php endif; ?>
    <?php foreach ($latest as $flight):
        // le détail (trace) d'un vol sur serveur privé reste réservé aux membres : même règle que ProfileController::flight()
        $canOpen = $flight['server_id'] === null || in_array((int) $flight['server_id'], $visible, true)
            || ($user !== null && (int) $user['id'] === (int) $flight['user_id']);
        $arrival = e(format_datetime($flight['ended_at']));
        ?>
        <tr>
            <td><a href="<?= e(url('/pilots/' . rawurlencode($flight['callsign']))) ?>"><?= e($flight['callsign']) ?></a></td>
            <td><?= e($flight['aircraft'] ?: '—') ?></td>
            <td><?php if ($canOpen): ?><a href="<?= e(url('/flights/' . $flight['id'])) ?>"><?= $arrival ?></a><?php else: ?><?= $arrival ?><?php endif; ?></td>
            <td><?= e(format_duration($flight['duration'])) ?></td>
            <td><?= e(number_format((float) $flight['distance_nm'], 0, ',', ' ')) ?> NM</td>
            <td><?= e($flight['server_name'] ?? '—') ?><?= $flight['server_private'] ? ' 🔒' : '' ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
