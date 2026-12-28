<?php
/*
 * Exemple de config/config.php — ce fichier est normalement généré par l'installeur
 * (public/install ou bin/install.php). Ne versionnez jamais config.php : il contient des secrets.
 */
return [
    'db' => [
        'host' => 'localhost',
        'port' => 3306,
        'name' => 'ffs2play',
        'user' => 'ffs2play',
        'pass' => 'mot de passe',
        'prefix' => 'ffs2_',
    ],
    // 32 octets aléatoires en base64 : base64_encode(random_bytes(32))
    'app_key' => '',
    // adresse publique, à renseigner derrière un proxy ; vide = déduite de la requête
    'base_url' => '',
    // si base_url est en https, les pages web demandées en HTTP y sont redirigées ; false = désactivé (à utiliser si
    // un proxy HTTPS ne transmet pas X-Forwarded-Proto et que les pages se redirigent en boucle)
    // 'force_https' => true,
    // false si le serveur web ne réécrit pas les URL (liens en index.php/page)
    'pretty_urls' => true,
    // affiche le détail des erreurs (développement uniquement)
    'debug' => false,
    // transport d'e-mail imposé (file : écrit les e-mails dans storage/mail, tests) ; absent = réglage du back-office
    // 'mail_transport' => 'file',
    // protections de l'inscription (valeurs par défaut indiquées ; le défi ALTCHA se règle dans le back-office)
    // 'anti_bot' => [
    //     'min_seconds' => 3,        // délai minimal entre l'affichage du formulaire et son envoi (0 = aucun)
    //     'altcha_max' => 100000,    // difficulté du défi ALTCHA (nombre maximal à trouver par le navigateur)
    //     'check_dns' => true,       // refuse les adresses dont le domaine ne reçoit pas de courrier
    // ],
    // serveurs STUN où les clients découvrent leur port UDP public (valeurs par défaut indiquées ; [] = désactivé) ;
    // deux au moins, pour reconnaître un NAT symétrique. Ils voient l'adresse IP des pilotes.
    // 'stun_servers' => ['stun.l.google.com:19302', 'stun.cloudflare.com:3478'],
    // jeton GitHub facultatif (lecture des releases publiques : relève la limite de 60 requêtes / heure)
    // 'github' => ['token' => ''],
    // chemins facultatifs
    // 'paths' => ['keys' => __DIR__ . '/keys', 'storage' => __DIR__ . '/../storage'],
];
