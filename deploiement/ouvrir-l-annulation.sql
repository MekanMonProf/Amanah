-- --------------------------------------------------------------------------
-- Ouvre l'annulation des achats et des radiations.
--
-- Trois colonnes sur chacune des deux tables : la date de l'annulation, qui
-- l'a faite, et pourquoi. C'est `annule_le` qui décide — renseignée,
-- l'opération ne compte plus nulle part.
--
-- MODE D'EMPLOI
--   1. phpMyAdmin → dans la colonne de GAUCHE, cliquer sur la base de
--      l'application (celle que porte DB_DATABASE dans le .env du serveur).
--   2. Onglet SQL → coller tout ce fichier → Exécuter.
--   3. Lire le DERNIER tableau : les trois colonnes doivent valoir 1, et
--      `base` doit porter le nom attendu.
--
-- Il ne détruit rien et se relance sans dommage : chaque colonne n'est posée
-- que si elle manque.
-- --------------------------------------------------------------------------

SET NAMES utf8mb4;

-- ---- 1. Où sommes-nous, et dans quel état ? ------------------------------
-- Si `base` n'est pas la base de l'application, ARRÊTEZ-VOUS ICI.

SELECT
    DATABASE() AS base,
    (SELECT COUNT(*) FROM information_schema.TABLES
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'migrations') AS est_bien_amanah,
    (SELECT COUNT(*) FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'achats_actions'
        AND COLUMN_NAME = 'annule_le') AS achats_avant,
    (SELECT COUNT(*) FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'radiations'
        AND COLUMN_NAME = 'annule_le') AS radiations_avant;


-- ---- 2. Les colonnes ------------------------------------------------------
-- Posées par requête préparée plutôt que par ADD COLUMN IF NOT EXISTS : la
-- forme courte est propre à MariaDB, celle-ci passe partout et ne fait rien —
-- sans erreur — quand les colonnes sont déjà là. Un script qui s'arrête au
-- milieu laisserait le travail à moitié fait.

SET @manque := (
    SELECT COUNT(*) = 0 FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'achats_actions'
       AND COLUMN_NAME = 'annule_le');

SET @poser := IF(@manque,
    'ALTER TABLE `achats_actions`
        ADD COLUMN `annule_le` timestamp NULL DEFAULT NULL COMMENT ''Date de l''''annulation ; null = l''''opération compte.'',
        ADD COLUMN `annule_par` bigint(20) unsigned NULL DEFAULT NULL COMMENT ''Qui a annulé.'',
        ADD COLUMN `motif_annulation` varchar(500) NULL DEFAULT NULL COMMENT ''Pourquoi, dans les mots de qui a annulé.'',
        ADD KEY `achats_actions_annule_le_index` (`annule_le`),
        ADD CONSTRAINT `achats_actions_annule_par_foreign` FOREIGN KEY (`annule_par`) REFERENCES `users` (`id`) ON DELETE SET NULL',
    'DO 0');

PREPARE requete FROM @poser;
EXECUTE requete;
DEALLOCATE PREPARE requete;


SET @manque := (
    SELECT COUNT(*) = 0 FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'radiations'
       AND COLUMN_NAME = 'annule_le');

SET @poser := IF(@manque,
    'ALTER TABLE `radiations`
        ADD COLUMN `annule_le` timestamp NULL DEFAULT NULL COMMENT ''Date de l''''annulation ; null = l''''opération compte.'',
        ADD COLUMN `annule_par` bigint(20) unsigned NULL DEFAULT NULL COMMENT ''Qui a annulé.'',
        ADD COLUMN `motif_annulation` varchar(500) NULL DEFAULT NULL COMMENT ''Pourquoi, dans les mots de qui a annulé.'',
        ADD KEY `radiations_annule_le_index` (`annule_le`),
        ADD CONSTRAINT `radiations_annule_par_foreign` FOREIGN KEY (`annule_par`) REFERENCES `users` (`id`) ON DELETE SET NULL',
    'DO 0');

PREPARE requete FROM @poser;
EXECUTE requete;
DEALLOCATE PREPARE requete;


-- ---- 3. Le journal des migrations ----------------------------------------

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_10_090000_ouvre_l_annulation_des_achats_et_radiations', 10 FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM `migrations`
                    WHERE `migration` = '2026_12_10_090000_ouvre_l_annulation_des_achats_et_radiations');


-- ---- 4. Le verdict -------------------------------------------------------
-- Les trois colonnes doivent valoir 1.

SELECT
    DATABASE() AS base,
    (SELECT COUNT(*) = 3 FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'achats_actions'
        AND COLUMN_NAME IN ('annule_le', 'annule_par', 'motif_annulation')) AS achats_prets,
    (SELECT COUNT(*) = 3 FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'radiations'
        AND COLUMN_NAME IN ('annule_le', 'annule_par', 'motif_annulation')) AS radiations_pretes,
    (SELECT COUNT(*) FROM `migrations`
      WHERE `migration` = '2026_12_10_090000_ouvre_l_annulation_des_achats_et_radiations') AS journal_a_jour;
