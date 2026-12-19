<?php
declare(strict_types=1);

namespace Ffs2\Core;

/**
 * Fichiers de données de storage/, illisibles depuis le web même si le dossier y est accessible
 * (hébergement sans dossier privé, nginx sans .htaccess) : ils ont l'extension .php et commencent par une
 * ligne qui arrête PHP. Une requête web les exécute sans rien afficher ; le portail les lit comme du texte.
 */
final class PrivateFile
{
    public const EXTENSION = '.php';
    // __halt_compiler : la suite n'est jamais analysée, quel que soit son contenu
    private const HEADER = "<?php exit; __halt_compiler();\n";

    /** @param string $file chemin sans l'extension .php */
    public static function write(string $file, string $content): bool
    {
        $dir = dirname($file);
        if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
            error_log('FFS2play : dossier impossible à créer : ' . $dir);
            return false;
        }
        // écriture atomique ; le fichier temporaire est protégé lui aussi
        $tmp = $file . '.' . bin2hex(random_bytes(4)) . self::EXTENSION;
        if (@file_put_contents($tmp, self::HEADER . $content) === false) {
            @unlink($tmp);
            error_log('FFS2play : écriture impossible dans ' . $dir);
            return false;
        }
        @chmod($tmp, 0640);
        if (!@rename($tmp, $file . self::EXTENSION)) {
            @unlink($tmp);
            return false;
        }
        // ancien fichier en clair
        if (is_file($file)) {
            @unlink($file);
        }
        return true;
    }

    /** @param string $file chemin sans l'extension .php ; null si absent ou sans en-tête */
    public static function read(string $file): ?string
    {
        $content = @file_get_contents($file . self::EXTENSION);
        return is_string($content) && str_starts_with($content, self::HEADER) ? substr($content, strlen(self::HEADER)) : null;
    }
}
