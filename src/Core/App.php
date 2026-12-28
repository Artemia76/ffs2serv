<?php
declare(strict_types=1);

namespace Ffs2\Core;

use Ffs2\Auth\Auth;
use Ffs2\Auth\UserRepository;
use Ffs2\Domain\DiscordWidget;
use Ffs2\Domain\KeyManager;
use Ffs2\Domain\ReleaseCatalog;

/**
 * Conteneur de l'application : services créés à la demande, partagés pour la requête.
 */
final class App
{
    private static ?self $instance = null;

    private ?Database $db = null;
    private ?Settings $settings = null;
    private ?Session $session = null;
    private ?Csrf $csrf = null;
    private ?Router $router = null;
    private ?View $view = null;
    private ?Mailer $mailer = null;
    private ?Auth $auth = null;
    private ?KeyManager $keys = null;

    private function __construct(private Config $config)
    {
    }

    public static function boot(?Config $config = null): self
    {
        self::$instance = new self($config ?? Config::load());
        return self::$instance;
    }

    public static function get(): self
    {
        return self::$instance ?? self::boot();
    }

    public function config(): Config
    {
        return $this->config;
    }

    public function installed(): bool
    {
        return $this->config->get('db') !== null;
    }

    public function db(): Database
    {
        return $this->db ??= new Database((array) $this->config->get('db', []));
    }

    public function settings(): Settings
    {
        return $this->settings ??= new Settings($this->installed() ? $this->db() : null);
    }

    public function session(): Session
    {
        return $this->session ??= new Session();
    }

    public function csrf(): Csrf
    {
        return $this->csrf ??= new Csrf($this->session());
    }

    public function router(): Router
    {
        return $this->router ??= new Router((bool) $this->config->get('pretty_urls', true));
    }

    public function view(): View
    {
        return $this->view ??= new View();
    }

    public function mailer(): Mailer
    {
        return $this->mailer ??= new Mailer($this->settings(), $this->config->storageDir(), $this->config->get('mail_transport'));
    }

    /** Limiteur de tentatives ; par défaut 20 par IP et 5 par identifiant sur 15 min */
    public function limiter(int $window = 900, int $maxPerIp = 20, int $maxPerIdentifier = 5): RateLimiter
    {
        return new RateLimiter($this->db(), $window, $maxPerIp, $maxPerIdentifier);
    }

    /** Défi anti-robot de l'inscription ; clé HMAC dérivée de la clé applicative */
    public function altcha(): Altcha
    {
        return new Altcha(
            $this->db(),
            hash_hmac('sha256', 'altcha', $this->appKey(), true),
            (int) $this->config->get('anti_bot.altcha_max', Altcha::DEFAULT_MAX_NUMBER)
        );
    }

    public function users(): UserRepository
    {
        return new UserRepository($this->db());
    }

    public function auth(): Auth
    {
        return $this->auth ??= new Auth($this->session(), fn () => $this->users());
    }

    public function keys(): KeyManager
    {
        return $this->keys ??= new KeyManager($this->config->keysDir());
    }

    /** Releases GitHub des logiciels (mises à jour, page de téléchargement) */
    public function releases(): ReleaseCatalog
    {
        return new ReleaseCatalog(
            $this->config->storageDir() . '/cache',
            (string) $this->config->get('github.token', ''),
            (string) $this->config->get('github.api', 'https://api.github.com')
        );
    }

    /** Membres en ligne sur le serveur Discord (page d'accueil) */
    public function discord(): DiscordWidget
    {
        return new DiscordWidget(
            $this->config->storageDir() . '/cache',
            $this->settings()->get('discord_guild_id'),
            (string) $this->config->get('discord.api', 'https://discord.com/api')
        );
    }

    /** Clé applicative (32 octets) : chiffrement des clés AES des clients stockées en base */
    public function appKey(): string
    {
        $key = base64_decode((string) $this->config->get('app_key', ''), true);
        if ($key === false || strlen($key) !== 32) {
            throw new \RuntimeException('Clé applicative absente ou invalide dans la configuration');
        }
        return $key;
    }

    /** URL absolue de la racine du portail (aide de connexion ffs2play) */
    public function baseUrl(): string
    {
        $configured = (string) $this->config->get('base_url', '');
        return $configured !== '' ? rtrim($configured, '/') : Request::origin() . $this->router()->basePath();
    }

    /**
     * Adresse HTTPS d'une page demandée en HTTP, null s'il n'y a pas lieu de rediriger. Uniquement si base_url est en
     * HTTPS. Jamais pour /api/ (ni action.php, qui ne passe pas ici) : des clients ffs2play les appellent en HTTP.
     */
    public function httpsRedirect(): ?string
    {
        $base = parse_url((string) $this->config->get('base_url', ''));
        if (!is_array($base) || strtolower($base['scheme'] ?? '') !== 'https' || empty($base['host'])
            || !$this->config->get('force_https', true) || Request::isHttps()
            || !in_array(Request::method(), ['GET', 'HEAD'], true)
            || str_starts_with($this->router()->currentPath(), '/api/')) {
            return null;
        }
        // proxy qui n'annonce pas le protocole d'origine : le visiteur est peut-être déjà en HTTPS (boucle)
        if (empty($_SERVER['HTTP_X_FORWARDED_PROTO'])
            && (!empty($_SERVER['HTTP_X_FORWARDED_FOR']) || !empty($_SERVER['HTTP_FORWARDED']) || !empty($_SERVER['HTTP_VIA']))) {
            return null;
        }
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        return 'https://' . $base['host'] . (isset($base['port']) ? ':' . $base['port'] : '') . (str_starts_with($uri, '/') ? $uri : '/');
    }

    /** URL absolue d'une page (liens envoyés par e-mail) */
    public function absoluteUrl(string $path, array $query = []): string
    {
        $relative = $this->router()->url($path, $query);
        $basePath = $this->router()->basePath();
        if ($basePath !== '' && str_starts_with($relative, $basePath)) {
            $relative = substr($relative, strlen($basePath));
        }
        return $this->baseUrl() . $relative;
    }
}
