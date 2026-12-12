-- --------------------------------------------------------------------------
-- Crée la table des pièces jointes d'un achat : plusieurs reçus par achat.
--
-- Une souscription se règle souvent en plusieurs envois, et la colonne unique
-- `photo_facture_path` n'en gardait qu'un. Une ligne par pièce, donc, avec le
-- nom d'origine que la colonne ne gardait pas.
--
-- `photo_facture_path` N'EST PAS SUPPRIMÉE. Son contenu est recopié ici, et
-- plus rien ne l'écrit. La laisser en place veut dire que l'ordre entre ce
-- script et le dépôt de l'archive n'a aucune importance : ni l'un ni l'autre
-- ne casse quoi que ce soit s'il passe en premier.
--
-- MODE D'EMPLOI
--   1. phpMyAdmin → dans la colonne de GAUCHE, cliquer sur la base de
--      l'application (celle que porte DB_DATABASE dans le .env du serveur).
--   2. Onglet SQL → coller tout ce fichier → Exécuter.
--   3. Lire le DERNIER tableau : `table_posee` et `journal_a_jour` doivent
--      valoir 1, et `base` porter le nom attendu.
--
-- Il se relance sans dommage : la table n'est créée que si elle manque, et la
-- reprise des factures ne recopie pas ce qui s'y trouve déjà.
-- --------------------------------------------------------------------------

SET NAMES utf8mb4;

-- ---- 1. Où sommes-nous ? -------------------------------------------------
-- Si `base` n'est pas la base de l'application, ARRÊTEZ-VOUS ICI.

SELECT
    DATABASE() AS base,
    (SELECT COUNT(*) FROM information_schema.TABLES
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'migrations') AS est_bien_amanah,
    (SELECT COUNT(*) FROM information_schema.TABLES
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pieces_achat') AS table_avant,
    (SELECT COUNT(*) FROM `achats_actions`
      WHERE `photo_facture_path` IS NOT NULL AND `photo_facture_path` <> '') AS factures_a_reprendre;


-- ---- 2. La table ----------------------------------------------------------

CREATE TABLE IF NOT EXISTS `pieces_achat` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `achat_id` bigint(20) unsigned NOT NULL,
  `fichier_path` varchar(255) NOT NULL COMMENT 'Chemin sur le disque privé — jamais servi directement.',
  `nom_fichier` varchar(255) NOT NULL COMMENT 'Le nom d''origine, rendu au téléchargement.',
  `taille` bigint(20) unsigned NOT NULL COMMENT 'En octets, pour l''annoncer avant le clic.',
  `deposee_par` bigint(20) unsigned DEFAULT NULL COMMENT 'Qui l''a jointe.',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `pieces_achat_achat_id_index` (`achat_id`),
  KEY `pieces_achat_deposee_par_foreign` (`deposee_par`),
  CONSTRAINT `pieces_achat_achat_id_foreign`
    FOREIGN KEY (`achat_id`) REFERENCES `achats_actions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `pieces_achat_deposee_par_foreign`
    FOREIGN KEY (`deposee_par`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ---- 3. La reprise des factures déjà jointes ------------------------------
-- Le nom d'origine n'a jamais été gardé : on rend celui du stockage, qui vaut
-- mieux que rien. Le NOT EXISTS empêche un second passage de tout doubler.

INSERT INTO `pieces_achat` (`achat_id`, `fichier_path`, `nom_fichier`, `taille`, `deposee_par`, `created_at`, `updated_at`)
SELECT
    a.`id`,
    a.`photo_facture_path`,
    SUBSTRING_INDEX(a.`photo_facture_path`, '/', -1),
    0,
    a.`saisi_par`,
    COALESCE(a.`created_at`, NOW()),
    NOW()
  FROM `achats_actions` a
 WHERE a.`photo_facture_path` IS NOT NULL
   AND a.`photo_facture_path` <> ''
   AND NOT EXISTS (
       SELECT 1 FROM `pieces_achat` p
        WHERE p.`achat_id` = a.`id`
          AND p.`fichier_path` = a.`photo_facture_path`);


-- ---- 4. Le journal des migrations ----------------------------------------

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_12_090000_cree_les_pieces_d_un_achat', 11 FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM `migrations`
                    WHERE `migration` = '2026_12_12_090000_cree_les_pieces_d_un_achat');


-- ---- 5. Le verdict -------------------------------------------------------

SELECT
    DATABASE() AS base,
    (SELECT COUNT(*) FROM information_schema.TABLES
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pieces_achat') AS table_posee,
    (SELECT COUNT(*) FROM `pieces_achat`) AS pieces_reprises,
    (SELECT COUNT(*) FROM `migrations`
      WHERE `migration` = '2026_12_12_090000_cree_les_pieces_d_un_achat') AS journal_a_jour;
