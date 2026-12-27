-- Port UDP public (fiche 0015 de la suite) : port que la box ou l'opérateur donne au client en IPv4, découvert par STUN.
-- NULL = inconnu, les pairs utilisent alors `port` (port local).

ALTER TABLE {slots}
    ADD COLUMN ext_port SMALLINT UNSIGNED NULL AFTER port;
