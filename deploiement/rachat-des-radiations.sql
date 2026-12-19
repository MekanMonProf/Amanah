-- --------------------------------------------------------------------------
-- Rachat des actions radiées par le Waqf Dolel Xamxam
-- (règle de gestion du 18/12/2026)
--
-- 1. Prépare la table des achats : un type « rachat », et le lien vers la
--    radiation rachetée ; et la table des radiations : le moment du rachat,
--    choisi à chaque radiation (après le délai, le jour même, au versement).
--    Les radiations existantes prennent « après le délai ».
-- 2. Rattrape les radiations depuis la dernière distribution de dividendes :
--    chacune reçoit son rachat par le Waqf, sur le compte waqf du Waqf, daté
--    de la radiation + le délai de radiation (31 jours aujourd'hui). Seules
--    celles dont le rachat tombe APRÈS le dernier mois distribué sont prises :
--    aucun dividende déjà versé n'est touché.
--
-- MODE D'EMPLOI
--   1. phpMyAdmin → colonne de GAUCHE → la base de l'application
--      (waqfdole_gestionactionnaires_bd).
--   2. Onglet SQL → coller tout ce fichier → Exécuter.
--   3. Un seul tableau s'affiche à la fin : envoyez-en la capture.
--
-- Il se relance sans dommage : la structure n'est posée que si elle manque,
-- et une radiation déjà rachetée ne l'est pas deux fois.
-- --------------------------------------------------------------------------

SET NAMES utf8mb4;

-- ---- 1. La structure -----------------------------------------------------

ALTER TABLE `achats_actions`
    MODIFY `type_achat` ENUM('initial','rajout','complement','benefice','rachat') NOT NULL;

SET @manque := (
    SELECT COUNT(*) = 0 FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'achats_actions'
       AND COLUMN_NAME = 'radiation_id');

SET @poser := IF(@manque,
    'ALTER TABLE `achats_actions`
        ADD COLUMN `radiation_id` bigint(20) unsigned NULL DEFAULT NULL COMMENT ''Radiation dont cet achat est le rachat par le Waqf ; null pour un achat ordinaire.'',
        ADD CONSTRAINT `achats_actions_radiation_id_foreign` FOREIGN KEY (`radiation_id`) REFERENCES `radiations` (`id`) ON DELETE SET NULL',
    'DO 0');

PREPARE requete FROM @poser;
EXECUTE requete;
DEALLOCATE PREPARE requete;

SET @manque := (
    SELECT COUNT(*) = 0 FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'radiations'
       AND COLUMN_NAME = 'mode_rachat');

SET @poser := IF(@manque,
    'ALTER TABLE `radiations`
        ADD COLUMN `mode_rachat` ENUM(''apres_delai'',''jour_radiation'',''jour_versement'') NOT NULL DEFAULT ''apres_delai'' COMMENT ''Quand le Waqf devient propriétaire des actions radiées.''',
    'DO 0');

PREPARE requete FROM @poser;
EXECUTE requete;
DEALLOCATE PREPARE requete;

SET @lot := (SELECT COALESCE(MAX(batch), 0) + 1 FROM `migrations`);

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_19_090000_ouvre_le_rachat_des_radiations_par_le_waqf', @lot FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM `migrations`
                    WHERE `migration` = '2026_12_19_090000_ouvre_le_rachat_des_radiations_par_le_waqf');

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_19_100000_ajoute_le_mode_de_rachat_aux_radiations', @lot FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM `migrations`
                    WHERE `migration` = '2026_12_19_100000_ajoute_le_mode_de_rachat_aux_radiations');


-- ---- 2. Le rattrapage ----------------------------------------------------

-- Le compte waqf du Waqf Dolel Xamxam.
SET @waqf_investisseur := (SELECT id FROM investisseurs
                            WHERE nom = 'Waqf Dolel Xamxam' AND type_personne = 'morale'
                            ORDER BY id LIMIT 1);
SET @waqf_compte := (SELECT id FROM comptes_investissement
                      WHERE investisseur_id = @waqf_investisseur AND categorie = 'waqf'
                      ORDER BY id LIMIT 1);

-- Le délai pendant lequel l'investisseur sortant touche encore le dividende.
SET @delai := COALESCE((SELECT delai_radiation_jours FROM parametres_dividendes ORDER BY id LIMIT 1), 31);

-- Le dernier mois distribué côté waqf : un rachat ne doit pas tomber dedans.
SET @dernier_mois := (SELECT MAX(periode) FROM baremes_dividendes WHERE categorie = 'waqf');
SET @fin_dernier_mois := IF(@dernier_mois IS NULL, '1900-01-01', LAST_DAY(@dernier_mois));

SET @rachats_avant := (SELECT COUNT(*) FROM achats_actions WHERE radiation_id IS NOT NULL);

INSERT INTO achats_actions
    (compte_id, numero_achat, date_achat, type_achat, nombre_actions, prix_unitaire, montant,
     radiation_id, observations, observation_cle, observation_parametres, created_at, updated_at)
SELECT
    @waqf_compte,
    CONCAT('RACH-', r.numero_radiation),
    DATE_ADD(r.date_radiation, INTERVAL @delai DAY),
    'rachat',
    r.nombre_actions_radiees,
    r.prix_unitaire_action,
    r.montant_total,
    r.id,
    CONCAT('Rachat des actions radiées ', r.numero_radiation, ' — ', n.nom_affiche),
    'Rachat des actions radiées :numero — :investisseur',
    JSON_OBJECT('numero', r.numero_radiation, 'investisseur', n.nom_affiche),
    NOW(), NOW()
FROM radiations r
JOIN comptes_investissement c ON c.id = r.compte_id
JOIN (
    SELECT id,
           IF(type_personne = 'morale' AND TRIM(COALESCE(raison_sociale, '')) <> '',
              TRIM(raison_sociale),
              TRIM(CONCAT(COALESCE(nom, ''), ' ', COALESCE(prenom, '')))) AS nom_affiche
      FROM investisseurs
) n ON n.id = c.investisseur_id
WHERE @waqf_compte IS NOT NULL
  AND r.annule_le IS NULL
  AND r.mode_rachat = 'apres_delai'
  AND c.investisseur_id <> @waqf_investisseur
  AND DATE_ADD(r.date_radiation, INTERVAL @delai DAY) > @fin_dernier_mois
  AND NOT EXISTS (SELECT 1 FROM achats_actions a WHERE a.radiation_id = r.id)
  AND NOT EXISTS (SELECT 1 FROM achats_actions a WHERE a.numero_achat = CONCAT('RACH-', r.numero_radiation));

-- Compté plutôt que ROW_COUNT() : phpMyAdmin glisse ses propres requêtes
-- entre deux instructions, et ROW_COUNT() y revenait à 0.
SET @rachats_crees := (SELECT COUNT(*) FROM achats_actions WHERE radiation_id IS NOT NULL) - @rachats_avant;

-- Le compte du Waqf doit être ouvert avant son premier rachat.
UPDATE comptes_investissement
   SET date_ouverture = (SELECT MIN(date_achat) FROM achats_actions WHERE compte_id = @waqf_compte)
 WHERE id = @waqf_compte
   AND date_ouverture > (SELECT MIN(date_achat) FROM achats_actions WHERE compte_id = @waqf_compte);

INSERT INTO audit_logs (user_id, action, entite, entite_id, donnees_avant, donnees_apres, ip_address, created_at)
SELECT NULL, 'creation', 'achat', NULL, NULL,
       JSON_OBJECT(
           'operation', 'rattrapage du rachat des radiations par le Waqf (règle du 18/12/2026)',
           'depuis', 'dernière distribution waqf',
           'dernier_mois_distribue', @dernier_mois,
           'delai_jours', @delai,
           'rachats_crees', @rachats_crees,
           'actions', (SELECT COALESCE(SUM(nombre_actions), 0) FROM achats_actions WHERE type_achat = 'rachat')
       ),
       '127.0.0.1', NOW()
 WHERE @rachats_crees > 0;


-- ---- 3. Le verdict (un seul tableau) -------------------------------------

SELECT
    DATABASE() AS base,
    (SELECT COUNT(*) FROM information_schema.COLUMNS
      WHERE (TABLE_SCHEMA, TABLE_NAME, COLUMN_NAME) IN ((DATABASE(), 'achats_actions', 'radiation_id'), (DATABASE(), 'radiations', 'mode_rachat'))) = 2 AS structure_prete,
    (SELECT numero_compte FROM comptes_investissement WHERE id = @waqf_compte) AS compte_du_waqf,
    @dernier_mois AS dernier_mois_distribue,
    @delai AS delai_jours,
    @rachats_avant AS rachats_avant,
    @rachats_crees AS rachats_crees,
    (SELECT COUNT(*) FROM achats_actions WHERE type_achat = 'rachat') AS rachats_total,
    (SELECT COALESCE(SUM(nombre_actions), 0) FROM achats_actions WHERE type_achat = 'rachat') AS actions_rachetees,
    (SELECT CONCAT(MIN(date_achat), ' → ', MAX(date_achat)) FROM achats_actions WHERE type_achat = 'rachat') AS dates_des_rachats;
