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
