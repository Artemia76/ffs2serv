<?php
declare(strict_types=1);

namespace Ffs2\Web;

/**
 * Fichiers lus par les moteurs de recherche : robots.txt et plan du site
 */
final class SeoController extends Controller
{
    /** Pages proposées à l'indexation ; les profils, serveurs et équipes sont découverts par les liens */
    private const PAGES = ['/', '/servers', '/teams', '/telechargements'];

    /**
     * GET /robots.txt. Rien n'est interdit : un robot doit pouvoir lire une page pour y voir sa balise noindex.
     * Sans réécriture d'URL, cette route n'est pas atteinte : voir le README (fichier à créer à la racine web).
     */
    public function robots(): void
    {
        header('Content-Type: text/plain; charset=utf-8');
        echo "User-agent: *\nDisallow:\n\nSitemap: " . $this->app->absoluteUrl('/sitemap.xml') . "\n";
    }

    /** GET /sitemap.xml */
    public function sitemap(): void
    {
        header('Content-Type: application/xml; charset=utf-8');
        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach (self::PAGES as $path) {
            echo '  <url><loc>' . e($this->app->absoluteUrl($path)) . "</loc></url>\n";
        }
        echo "</urlset>\n";
    }
}
