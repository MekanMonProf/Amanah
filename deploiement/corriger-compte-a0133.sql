-- ============================================================================
-- Correction du compte A0133-COM (Abdou Khadir MBACKE)
--
-- Motif : deux erreurs de reprise se sont ajoutées.
--
--   1. La radiation R031 (70 actions) est datée du 16/07/2026 en production,
--      du 01/05/2026 au classeur. AMANAH a donc payé mai, juin et juillet sur
--      ces 70 actions déjà sorties (132, 137, 181 et 118 actions au lieu de
--      62, 65, 105 et 109), puis réinvesti ce surplus (5, 6 et 7 actions en
--      mai, juin et juillet au lieu de 3, 2 et 4).
--
--   2. La reprise du 05/11/2026 a ajouté une seconde fois les dividendes de
--      mai à août du classeur, et trois réinvestissements sans achat :
--      7 écritures sans pièce liée.
--
-- Résultat avant correction : 9 actions en trop et 119 341 CFA de trop au
-- solde (2 969 341,44 au lieu de 2 850 000,44).
--
-- Le script aligne le compte sur le classeur (feuilles Base_de_donnees,
-- ACHATS et RADIEES) :
--   - R031 redatée au 01/05/2026, ainsi que son écriture de radiation ;
--   - dividendes de mai à août ramenés à 62, 65, 105 et 109 actions ;
--   - réinvestissements de mai à juillet ramenés à 3, 2 et 4 actions ;
--   - les 7 écritures en double du 05/11 supprimées ;
--   - les soldes recalculés, écriture par écriture.
-- Après correction : 0 action, et 119 341 CFA de moins au solde :
-- 2 850 000,44 CFA si le capital de RAD-00069 reste à verser, 0,44 CFA
-- (l'arrondi) s'il est déjà versé.
--
-- GARDE-FOU : le script ne fait rien si une seule des lignes visées n'est pas
-- exactement dans l'état relevé le 31/12/2026, ou si un dividende de
-- septembre 2026 ou après existe déjà sur ce compte. Il peut donc être relancé
-- sans danger : la seconde fois, il répond « RIEN FAIT ».
--
-- Le versement des 2 850 000 CFA ne se fait PAS ici : il s'enregistre dans
-- AMANAH, bouton de paiement du dossier, avec sa vraie date et sa référence.
--
-- À lancer dans phpMyAdmin, onglet SQL, sur waqfdole_gestionactionnaires_bd.
-- ============================================================================

SELECT DATABASE() AS base_utilisee;

SET @compte := (SELECT id FROM comptes_investissement
                 WHERE numero_compte = 'A0133-COM' AND categorie = 'commercial');

SET @solde_avant := (SELECT solde_apres FROM ecritures_compte_financier
                      WHERE compte_id = @compte ORDER BY id DESC LIMIT 1);

-- Chaque ligne visée, dans l'état exact relevé : 1 si elle y est.
-- R031 peut déjà avoir été redatée au 01/05 depuis l'écran de la radiation :
-- c'était le cas en production le 31/12, son écriture restant au 16/07.
SET @r031_date := (SELECT DATE_FORMAT(date_radiation, '%Y-%m-%d') FROM radiations WHERE id = 41);
SET @r031 := (SELECT COUNT(*) FROM radiations
               WHERE id = 41 AND compte_id = @compte AND numero_radiation = 'R031'
                 AND date_radiation IN ('2026-07-16', '2026-05-01') AND nombre_actions_radiees = 70);

SET @dividendes := (SELECT COUNT(*) FROM dividendes WHERE compte_id = @compte AND (
                      (id = 3672 AND periode = '2026-05-01' AND nombre_actions = 132) OR
                      (id = 4062 AND periode = '2026-06-01' AND nombre_actions = 137) OR
                      (id = 4456 AND periode = '2026-07-01' AND nombre_actions = 181) OR
                      (id = 4864 AND periode = '2026-08-01' AND nombre_actions = 118)));

SET @achats := (SELECT COUNT(*) FROM achats_actions WHERE compte_id = @compte AND (
                  (id = 2203 AND numero_achat = 'REINV-A0133-202605-C' AND nombre_actions = 5) OR
                  (id = 2328 AND numero_achat = 'REINV-A0133-202606-C' AND nombre_actions = 6) OR
                  (id = 2454 AND numero_achat = 'REINV-A0133-202607-C' AND nombre_actions = 7)));

SET @ecritures := (SELECT COUNT(*) FROM ecritures_compte_financier WHERE compte_id = @compte AND (
                     (id = 5224 AND montant =  132924.00) OR
                     (id = 5225 AND montant = -125000.00) OR
                     (id = 5751 AND montant =  137000.00) OR
                     (id = 5752 AND montant = -150000.00) OR
                     (id = 6292 AND montant =  181181.00) OR
                     (id = 6293 AND montant = -175000.00) OR
                     (id = 6294 AND montant = 1750000.00 AND reference_id = 41)));

-- Repérées par leur numéro et leur montant, pas par l'heure de création :
-- phpMyAdmin peut l'afficher dans un autre fuseau que la sauvegarde.
SET @doublons := (SELECT COUNT(*) FROM ecritures_compte_financier
                   WHERE compte_id = @compte AND reference_type IS NULL AND (
                     (id = 7463 AND montant =   62434.00) OR
                     (id = 7464 AND montant =  -75000.00) OR
                     (id = 7466 AND montant =   65000.00) OR
                     (id = 7467 AND montant =  -50000.00) OR
                     (id = 7469 AND montant =  105105.00) OR
                     (id = 7470 AND montant = -100000.00) OR
                     (id = 7472 AND montant =  109218.00)));

SET @doublons_somme := (SELECT COALESCE(SUM(montant), 0) FROM ecritures_compte_financier
                         WHERE compte_id = @compte AND id IN (7463, 7464, 7466, 7467, 7469, 7470, 7472));

SET @deja_distribue := (SELECT COUNT(*) FROM dividendes
                         WHERE compte_id = @compte AND periode >= '2026-09-01');

SET @ok := (@compte IS NOT NULL AND @r031 = 1 AND @dividendes = 4 AND @achats = 3
            AND @ecritures = 7 AND @doublons = 7 AND @doublons_somme = 116757.00
            AND @deja_distribue = 0);

-- Ce qui va être corrigé
SELECT @compte AS compte_id, @ok AS feu_vert, @solde_avant AS solde_avant,
       @r031 AS r031_sur_1, @dividendes AS dividendes_sur_4, @achats AS reinvestissements_sur_3,
       @ecritures AS ecritures_sur_7, @doublons AS doublons_sur_7,
       @deja_distribue AS dividendes_apres_aout;

START TRANSACTION;

-- 1. R031 à sa date du classeur
UPDATE radiations SET date_radiation = '2026-05-01', updated_at = NOW()
 WHERE @ok = 1 AND id = 41;
UPDATE ecritures_compte_financier SET date_ecriture = '2026-05-01'
 WHERE @ok = 1 AND id = 6294;

-- 2. Dividendes de mai à août sur les actions réellement détenues
UPDATE dividendes SET nombre_actions =  62, montant_calcule =  62434.00, updated_at = NOW() WHERE @ok = 1 AND id = 3672;
UPDATE dividendes SET nombre_actions =  65, montant_calcule =  65000.00, updated_at = NOW() WHERE @ok = 1 AND id = 4062;
UPDATE dividendes SET nombre_actions = 105, montant_calcule = 105105.00, updated_at = NOW() WHERE @ok = 1 AND id = 4456;
UPDATE dividendes SET nombre_actions = 109, montant_calcule = 109218.00, updated_at = NOW() WHERE @ok = 1 AND id = 4864;

UPDATE ecritures_compte_financier SET montant =  62434.00 WHERE @ok = 1 AND id = 5224;
UPDATE ecritures_compte_financier SET montant =  65000.00 WHERE @ok = 1 AND id = 5751;
UPDATE ecritures_compte_financier SET montant = 105105.00 WHERE @ok = 1 AND id = 6292;
UPDATE ecritures_compte_financier SET montant = 109218.00 WHERE @ok = 1 AND id = 6855;

-- 3. Réinvestissements de mai à juillet
UPDATE achats_actions SET nombre_actions = 3, montant =  75000.00, updated_at = NOW() WHERE @ok = 1 AND id = 2203;
UPDATE achats_actions SET nombre_actions = 2, montant =  50000.00, updated_at = NOW() WHERE @ok = 1 AND id = 2328;
UPDATE achats_actions SET nombre_actions = 4, montant = 100000.00, updated_at = NOW() WHERE @ok = 1 AND id = 2454;

UPDATE ecritures_compte_financier SET montant =  -75000.00 WHERE @ok = 1 AND id = 5225;
UPDATE ecritures_compte_financier SET montant =  -50000.00 WHERE @ok = 1 AND id = 5752;
UPDATE ecritures_compte_financier SET montant = -100000.00 WHERE @ok = 1 AND id = 6293;

-- 4. Les écritures en double de la reprise du 05/11
DELETE FROM ecritures_compte_financier
 WHERE @ok = 1 AND compte_id = @compte AND id IN (7463, 7464, 7466, 7467, 7469, 7470, 7472);

-- 5. Les soldes, recalculés dans l'ordre des écritures à partir de la
--    dernière qui n'a pas changé (id 4704, avril 2026)
SET @s := (SELECT solde_apres FROM ecritures_compte_financier WHERE id = 4704 AND compte_id = @compte);
UPDATE ecritures_compte_financier SET solde_apres = (@s := @s + montant)
 WHERE @ok = 1 AND compte_id = @compte AND id > 4704
 ORDER BY id;

SET @solde_apres := (SELECT solde_apres FROM ecritures_compte_financier
                      WHERE compte_id = @compte ORDER BY id DESC LIMIT 1);

INSERT INTO audit_logs (user_id, action, entite, entite_id, donnees_avant, donnees_apres, ip_address, created_at)
SELECT NULL, 'correction', 'compte', @compte,
       JSON_OBJECT('solde', @solde_avant, 'actions', 9, 'r031_date', @r031_date,
                   'dividendes_mai_aout_actions', '132/137/181/118',
                   'reinvestissements_mai_juillet_actions', '5/6/7'),
       JSON_OBJECT(
           'operation', 'alignement du compte A0133-COM sur le classeur',
           'motif', 'R031 mal datée (16/07 au lieu du 01/05) et dividendes de mai à août repris deux fois le 05/11/2026',
           'solde', @solde_apres, 'actions', 0, 'r031_date', '2026-05-01',
           'dividendes_mai_aout_actions', '62/65/105/109',
           'reinvestissements_mai_juillet_actions', '3/2/4',
           'ecritures_supprimees', '7463,7464,7466,7467,7469,7470,7472'
       ),
       '127.0.0.1', NOW()
 WHERE @ok = 1;

COMMIT;

-- Verdict
SET @actions := (SELECT
      (SELECT COALESCE(SUM(nombre_actions), 0) FROM achats_actions WHERE compte_id = @compte)
    - (SELECT COALESCE(SUM(nombre_actions_radiees), 0) FROM radiations WHERE compte_id = @compte AND annule_le IS NULL)
    - (SELECT COALESCE(SUM(nombre_actions), 0) FROM dons WHERE compte_source_id = @compte AND type_don = 'actions')
    + (SELECT COALESCE(SUM(nombre_actions), 0) FROM dons WHERE compte_destinataire_id = @compte AND type_don = 'actions'));

SELECT CASE
         WHEN @compte IS NULL THEN 'RIEN FAIT : compte A0133-COM introuvable'
         WHEN @ok = 0 AND @actions = 0
              AND (SELECT date_radiation FROM radiations WHERE id = 41) = '2026-05-01'
              AND NOT EXISTS (SELECT 1 FROM ecritures_compte_financier WHERE id IN (7463, 7464, 7466, 7467, 7469, 7470, 7472))
              THEN 'RIEN FAIT : le compte est déjà corrigé'
         WHEN @ok = 0 THEN 'RIEN FAIT : le compte n''est pas dans l''état attendu — ne rien toucher, me prévenir'
         WHEN @actions = 0 AND @solde_apres = @solde_avant - 119341.00 THEN CONCAT('FAIT : 0 action, solde ', @solde_apres, ' CFA (119 341 retirés)')
         ELSE CONCAT('À VÉRIFIER : ', @actions, ' action(s), solde ', @solde_apres)
       END AS verdict,
       @actions AS actions, @solde_apres AS solde;
