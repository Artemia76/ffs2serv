<?php
/*
 * Fichiers de storage/ : illisibles depuis le web, même sans .htaccess (nginx).
 */
use Ffs2\Core\PrivateFile;

echo "stockage privé\n";

$file = $work . '/prive/donnees.json';
$secret = "secret-de-test\n<?php echo 'fuite'; function cassee( { ?>\r\n";
@mkdir(dirname($file));
file_put_contents($file, 'ancien fichier en clair');
check_equal(null, PrivateFile::read($file), 'ancien fichier en clair non relu');
check(PrivateFile::write($file, $secret), 'écriture');
check_equal($secret, PrivateFile::read($file), 'relecture à l\'identique');
check(!is_file($file), 'ancien fichier en clair supprimé');
check_equal([$file . '.php'], glob(dirname($file) . '/*'), 'aucun fichier temporaire oublié');
exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=1 ' . escapeshellarg($file . '.php') . ' 2>&1', $output, $code);
check_equal(['', 0], [implode("\n", $output), $code], 'exécuté par une requête web : rien ne s\'affiche');
check_equal(null, PrivateFile::read($work . '/prive/absent'), 'fichier absent');

echo "transactions\n";
$deadlock = new PDOException('Deadlock found');
$deadlock->errorInfo = ['40001', 1213, 'Deadlock found'];
$tries = 0;
$result = $app->db()->transaction(function () use (&$tries, $deadlock) {
    if (++$tries < 3) {
        throw $deadlock;
    }
    return 'ok';
});
check_equal(['ok', 3], [$result, $tries], 'interblocage : transaction rejouée');
foreach (['interblocage permanent : abandon' => [$deadlock, 5], 'autre erreur : pas de nouvel essai' => [new RuntimeException('autre'), 1]] as $label => [$error, $expected]) {
    $tries = 0;
    $caught = null;
    try {
        $app->db()->transaction(function () use (&$tries, $error) {
            $tries++;
            throw $error;
        });
    } catch (Throwable $e) {
        $caught = $e;
    }
    check($caught === $error && $tries === $expected && !$app->db()->pdo()->inTransaction(), $label);
}
