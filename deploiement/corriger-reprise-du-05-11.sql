-- ============================================================================
-- Reprise du 05/11/2026 : correction de A0013-COM et A0192-COM
--
-- La reprise du 05/11 (import-ecritures-manquantes.csv, 24 lignes) a touché
-- 9 comptes. A0133-COM est déjà corrigé (corriger-compte-a0133.sql). Sur les
-- 8 autres, comparés au classeur le 31/12/2026 :
--
--   - A0126, A0248, A0256, A0341, A0361 : un versement d'octobre chacun,
--     conforme au classeur (montant, date, solde). Rien à faire.
--   - A0107-WAQF : 9 dividendes d'une action (9 017 CFA), ceux de l'action
--     que le classeur comptait en commercial. Les dividendes du compte waqf ne
--     la comptent pas : ce n'est pas un doublon. Rien à faire.
--   - A0013-COM : le réinvestissement d'août (25 000 CFA) a été retiré du
--     solde sans que l'action soit créée. Le script crée l'achat
--     REINV-A0013-202608-C (1 action, 31/08/2026) et y rattache l'écriture.
--     Le compte passe de 13 à 14 actions, comme au classeur. Le solde ne
--     change pas.
--   - A0192-COM : un dividende d'août de 3 006 CFA (3 actions), alors que la
--     radiation R030 du 03/07/2026 a retiré ses 4 actions (100 000 CFA versés,
--     feuille RADIEES). Il n'avait plus d'action en août. Le script retire ce
--     dividende : solde 15 042,38 -> 12 036,38 CFA.
--
-- GARDE-FOU : chaque partie ne fait rien si les lignes visées ne sont pas
-- exactement dans l'état relevé le 31/12/2026. Le script peut être relancé
-- sans danger.
--
-- À lancer dans phpMyAdmin, onglet SQL, sur waqfdole_gestionactionnaires_bd.
-- ============================================================================

SELECT DATABASE() AS base_utilisee;

-- ---------------------------------------------------------------- A0013-COM
SET @c13 := (SELECT id FROM comptes_investissement WHERE numero_compte = 'A0013-COM');

SET @ok13 := (@c13 IS NOT NULL
  AND (SELECT COUNT(*) FROM ecritures_compte_financier
        WHERE id = 7474 AND compte_id = @c13 AND type_ecriture = 'achat_action'
          AND montant = -25000.00 AND date_ecriture = '2026-08-31' AND reference_id IS NULL) = 1
  AND (SELECT COUNT(*) FROM achats_actions WHERE numero_achat = 'REINV-A0013-202608-C') = 0);

SET @actions13_avant := CAST((SELECT COALESCE(SUM(nombre_actions), 0) FROM achats_actions WHERE compte_id = @c13)
                      - (SELECT COALESCE(SUM(nombre_actions_radiees), 0) FROM radiations WHERE compte_id = @c13 AND annule_le IS NULL) AS SIGNED);

-- ---------------------------------------------------------------- A0192-COM
SET @c192 := (SELECT id FROM comptes_investissement WHERE numero_compte = 'A0192-COM');

SET @ok192 := (@c192 IS NOT NULL
  AND (SELECT COUNT(*) FROM ecritures_compte_financier
        WHERE id = 7473 AND compte_id = @c192 AND type_ecriture = 'dividende'
          AND montant = 3006.00 AND date_ecriture = '2026-08-01' AND reference_id IS NULL) = 1
  AND (SELECT COUNT(*) FROM dividendes WHERE compte_id = @c192 AND periode = '2026-08-01') = 0
  AND (SELECT COUNT(*) FROM radiations
        WHERE id = 42 AND compte_id = @c192 AND numero_radiation = 'R030' AND nombre_actions_radiees = 4) = 1);

SET @solde192_avant := CAST((SELECT solde_apres FROM ecritures_compte_financier WHERE compte_id = @c192 ORDER BY id DESC LIMIT 1) AS DECIMAL(15,2));

SELECT @ok13 AS feu_vert_a0013, @actions13_avant AS actions_a0013_avant,
       @ok192 AS feu_vert_a0192, @solde192_avant AS solde_a0192_avant;

START TRANSACTION;

-- A0013 : l'action du réinvestissement d'août
INSERT INTO achats_actions (compte_id, numero_achat, date_achat, type_achat, nombre_actions,
                            prix_unitaire, montant, observations, saisi_par, created_at, updated_at)
SELECT @c13, 'REINV-A0013-202608-C', '2026-08-31', 'benefice', 1, 25000.00, 25000.00,
       e.observations, 1, NOW(), NOW()
  FROM ecritures_compte_financier e
 WHERE @ok13 = 1 AND e.id = 7474;

SET @achat13 := (SELECT id FROM achats_actions WHERE numero_achat = 'REINV-A0013-202608-C');

UPDATE ecritures_compte_financier SET reference_type = 'achats_actions', reference_id = @achat13
 WHERE @ok13 = 1 AND id = 7474 AND @achat13 IS NOT NULL;

-- A0192 : le dividende d'août sans action
DELETE FROM ecritures_compte_financier WHERE @ok192 = 1 AND id = 7473 AND compte_id = @c192;

SET @s := (SELECT solde_apres FROM ecritures_compte_financier
            WHERE compte_id = @c192 AND id < 7473 ORDER BY id DESC LIMIT 1);
UPDATE ecritures_compte_financier SET solde_apres = (@s := @s + montant)
 WHERE @ok192 = 1 AND compte_id = @c192 AND id > 7473 ORDER BY id;

INSERT INTO audit_logs (user_id, action, entite, entite_id, donnees_avant, donnees_apres, ip_address, created_at)
SELECT NULL, 'correction', 'compte', @c13,
       JSON_OBJECT('actions', @actions13_avant, 'ecriture_7474', 'sans achat'),
       JSON_OBJECT('operation', 'achat manquant du réinvestissement d''août (reprise du 05/11/2026)',
                   'compte', 'A0013-COM', 'achat', 'REINV-A0013-202608-C', 'actions', @actions13_avant + 1),
       '127.0.0.1', NOW()
 WHERE @ok13 = 1;

INSERT INTO audit_logs (user_id, action, entite, entite_id, donnees_avant, donnees_apres, ip_address, created_at)
SELECT NULL, 'correction', 'compte', @c192,
       JSON_OBJECT('solde', @solde192_avant, 'ecriture_7473', 'dividende août 2026, 3 006 CFA'),
       JSON_OBJECT('operation', 'retrait d''un dividende d''août sans action (reprise du 05/11/2026)',
                   'compte', 'A0192-COM',
                   'motif', 'R030 du 03/07/2026 a radié ses 4 actions',
                   'solde', CAST(@solde192_avant - 3006.00 AS DECIMAL(15,2))),
       '127.0.0.1', NOW()
 WHERE @ok192 = 1;

COMMIT;

-- Verdict
SET @actions13 := CAST((SELECT COALESCE(SUM(nombre_actions), 0) FROM achats_actions WHERE compte_id = @c13)
                - (SELECT COALESCE(SUM(nombre_actions_radiees), 0) FROM radiations WHERE compte_id = @c13 AND annule_le IS NULL) AS SIGNED);
SET @solde192 := CAST((SELECT solde_apres FROM ecritures_compte_financier WHERE compte_id = @c192 ORDER BY id DESC LIMIT 1) AS DECIMAL(15,2));

SELECT 'A0013-COM' AS compte,
       CASE WHEN @ok13 = 1 AND @achat13 IS NOT NULL THEN CONCAT('FAIT : ', @actions13, ' actions')
            WHEN (SELECT reference_id FROM ecritures_compte_financier WHERE id = 7474) IS NOT NULL THEN 'RIEN FAIT : déjà corrigé'
            ELSE 'RIEN FAIT : pas dans l''état attendu — me prévenir' END AS verdict,
       @actions13 AS actions, (SELECT CAST(solde_apres AS DECIMAL(15,2)) FROM ecritures_compte_financier WHERE compte_id = @c13 ORDER BY id DESC LIMIT 1) AS solde
UNION ALL
SELECT 'A0192-COM',
       CASE WHEN @ok192 = 1 THEN CONCAT('FAIT : solde ', @solde192)
            WHEN NOT EXISTS (SELECT 1 FROM ecritures_compte_financier WHERE id = 7473) THEN 'RIEN FAIT : déjà corrigé'
            ELSE 'RIEN FAIT : pas dans l''état attendu — me prévenir' END,
       NULL, CAST(@solde192 AS DECIMAL(15,2));
