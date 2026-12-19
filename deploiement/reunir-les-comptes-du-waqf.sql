-- --------------------------------------------------------------------------
-- Tout ce qui appartient au Waqf Dolel Xamxam passe sur son compte waqf
-- (règle de gestion du 19/12/2026, étendue le même jour aux dividendes)
--
-- Complément de dons-au-waqf.sql, qui a déplacé les dons d'actions. Ici :
--   1. les dons d'argent faits au Waqf et arrivés sur un autre de ses comptes
--      passent sur son compte waqf ;
--   2. toutes les écritures de ses autres comptes (dividendes, dons reçus)
--      y passent aussi, à leur date ;
--   3. les soldes sont recalculés écriture par écriture : chaque solde est la
--      somme des mouvements qui le précèdent, comme l'application les tient ;
--   4. si le compte waqf atteint ainsi le prix d'une action, le réinvestissement
--      automatique achète ce qu'il peut, aujourd'hui, comme l'application le
--      ferait à l'arrivée de l'argent ;
--   5. les autres comptes du Waqf, devenus vides, sont fermés (supprimés).
--
-- Garde-fous : rien ne bouge si
--   - un autre compte du Waqf porte des achats, des radiations, des dividendes
--     calculés ou des dons émis : ils ne se déplacent pas en aveugle ;
--   - les soldes des comptes du Waqf ne suivaient déjà plus la somme des
--     mouvements ;
--   - l'argent déplacé aurait changé un réinvestissement passé (un mois où le
--     reste, après l'achat, aurait atteint le prix d'une action).
--
-- MODE D'EMPLOI
--   1. phpMyAdmin → colonne de GAUCHE → waqfdole_gestionactionnaires_bd.
--   2. Onglet SQL → coller tout ce fichier → Exécuter.
--   3. Un seul tableau s'affiche à la fin : envoyez-en la capture.
--
-- Il se relance sans dommage : une fois les comptes réunis, il ne trouve plus
-- rien à faire.
-- --------------------------------------------------------------------------

SET NAMES utf8mb4;

SET @waqf_investisseur := (SELECT id FROM investisseurs
                            WHERE nom = 'Waqf Dolel Xamxam' AND type_personne = 'morale'
                            ORDER BY id LIMIT 1);
SET @waqf_compte := (SELECT id FROM comptes_investissement
                      WHERE investisseur_id = @waqf_investisseur AND categorie = 'waqf'
                      ORDER BY id LIMIT 1);
SET @prix := (SELECT prix_unitaire_action FROM politiques_investissement WHERE categorie = 'waqf' LIMIT 1);

SET @numeros := (SELECT GROUP_CONCAT(numero_compte ORDER BY numero_compte SEPARATOR ', ')
                   FROM comptes_investissement
                  WHERE investisseur_id = @waqf_investisseur AND id <> @waqf_compte);

-- Ce qui ne se déplace pas en aveugle.
SET @inattendu := (SELECT
      (SELECT COUNT(*) FROM achats_actions a JOIN comptes_investissement c ON c.id = a.compte_id
        WHERE c.investisseur_id = @waqf_investisseur AND c.id <> @waqf_compte)
    + (SELECT COUNT(*) FROM radiations r JOIN comptes_investissement c ON c.id = r.compte_id
        WHERE c.investisseur_id = @waqf_investisseur AND c.id <> @waqf_compte)
    + (SELECT COUNT(*) FROM dividendes d JOIN comptes_investissement c ON c.id = d.compte_id
        WHERE c.investisseur_id = @waqf_investisseur AND c.id <> @waqf_compte)
    + (SELECT COUNT(*) FROM dons d JOIN comptes_investissement c ON c.id = d.compte_source_id
        WHERE c.investisseur_id = @waqf_investisseur AND c.id <> @waqf_compte));

-- Les écritures à déplacer.
DROP TEMPORARY TABLE IF EXISTS a_deplacer;
CREATE TEMPORARY TABLE a_deplacer AS
SELECT e.id, e.montant, e.type_ecriture
  FROM ecritures_compte_financier e
  JOIN comptes_investissement c ON c.id = e.compte_id
 WHERE c.investisseur_id = @waqf_investisseur AND c.id <> @waqf_compte;

SET @ecritures := (SELECT COUNT(*) FROM a_deplacer);
SET @montant := (SELECT COALESCE(SUM(montant), 0) FROM a_deplacer);
SET @dividendes := (SELECT COALESCE(SUM(montant), 0) FROM a_deplacer WHERE type_ecriture = 'dividende');
SET @premiere := (SELECT MIN(id) FROM a_deplacer);

SET @dons := (SELECT COUNT(*) FROM dons d JOIN comptes_investissement c ON c.id = d.compte_destinataire_id
               WHERE c.investisseur_id = @waqf_investisseur AND c.id <> @waqf_compte);

-- Garde-fou : les soldes du Waqf suivent-ils la somme des mouvements ?
SET @ecarts := (SELECT COUNT(*) FROM (
    SELECT e.solde_apres, SUM(e.montant) OVER (PARTITION BY e.compte_id ORDER BY e.id) AS cumul
      FROM ecritures_compte_financier e
      JOIN comptes_investissement c ON c.id = e.compte_id
     WHERE c.investisseur_id = @waqf_investisseur) t
  WHERE ABS(t.solde_apres - t.cumul) > 0.005);

-- Garde-fou : le compte waqf une fois l'argent ajouté. Un solde qui atteint le
-- prix d'une action sans être suivi d'un achat aurait déclenché un
-- réinvestissement dans le passé : on ne le réécrit pas. Seul le dernier solde
-- peut l'atteindre ; le réinvestissement se fait alors aujourd'hui.
SET @bloquants := (SELECT COUNT(*) FROM (
    SELECT e.id,
           SUM(e.montant) OVER (ORDER BY e.id) AS cumul,
           LEAD(e.type_ecriture) OVER (ORDER BY e.id) AS suivante
      FROM ecritures_compte_financier e
     WHERE e.compte_id = @waqf_compte
        OR e.id IN (SELECT id FROM a_deplacer)) t
  WHERE t.id >= @premiere AND t.suivante IS NOT NULL
    AND t.suivante <> 'achat_action' AND t.cumul >= @prix);

SET @ok := @waqf_compte IS NOT NULL AND @prix > 0 AND (@ecritures > 0 OR @dons > 0)
           AND @inattendu = 0 AND @ecarts = 0 AND @bloquants = 0;

SET @solde_waqf_avant := (SELECT solde_apres FROM ecritures_compte_financier WHERE compte_id = @waqf_compte ORDER BY id DESC LIMIT 1);

-- 1 et 2. Les dons et les écritures passent sur le compte waqf.
UPDATE dons d
  JOIN comptes_investissement c ON c.id = d.compte_destinataire_id
   SET d.compte_destinataire_id = @waqf_compte, d.updated_at = NOW()
 WHERE @ok AND c.investisseur_id = @waqf_investisseur AND c.id <> @waqf_compte;

UPDATE ecritures_compte_financier SET compte_id = @waqf_compte
 WHERE @ok AND id IN (SELECT id FROM a_deplacer);

-- 3. Les soldes recalculés, sur tous les comptes du Waqf.
UPDATE ecritures_compte_financier e
  JOIN (SELECT e2.id, SUM(e2.montant) OVER (PARTITION BY e2.compte_id ORDER BY e2.id) AS cumul
          FROM ecritures_compte_financier e2
          JOIN comptes_investissement c ON c.id = e2.compte_id
         WHERE c.investisseur_id = @waqf_investisseur) t ON t.id = e.id
   SET e.solde_apres = t.cumul
 WHERE @ok AND ABS(e.solde_apres - t.cumul) > 0.005;

-- 4. Le réinvestissement automatique, comme l'application le ferait.
SET @solde_reuni := (SELECT solde_apres FROM ecritures_compte_financier WHERE compte_id = @waqf_compte ORDER BY id DESC LIMIT 1);
SET @reinvesties := IF(@ok AND (SELECT reinvestissement_auto FROM comptes_investissement WHERE id = @waqf_compte),
                       FLOOR(@solde_reuni / @prix), 0);
SET @numero_auto := CONCAT('AUTO-', DATE_FORMAT(NOW(), '%Y%m%d%H%i%s'), '-', @waqf_compte, '-', FLOOR(100 + RAND() * 900));

INSERT INTO achats_actions
    (compte_id, numero_achat, date_achat, type_achat, nombre_actions, prix_unitaire, montant,
     observations, observation_cle, created_at, updated_at)
SELECT @waqf_compte, @numero_auto, CURDATE(), 'benefice', @reinvesties, @prix, @reinvesties * @prix,
       'Réinvestissement automatique', 'Réinvestissement automatique', NOW(), NOW()
  FROM DUAL
 WHERE @reinvesties > 0;

INSERT INTO ecritures_compte_financier
    (compte_id, type_ecriture, montant, solde_apres, reference_type, reference_id, date_ecriture,
     observations, observation_cle, created_at)
SELECT @waqf_compte, 'achat_action', -(@reinvesties * @prix), @solde_reuni - @reinvesties * @prix,
       'achats_actions', a.id, CURDATE(), 'Réinvestissement automatique', 'Réinvestissement automatique', NOW()
  FROM achats_actions a
 WHERE @reinvesties > 0 AND BINARY a.numero_achat = BINARY @numero_auto;

-- 5. Les autres comptes du Waqf, vides désormais, sont fermés.
DELETE c FROM comptes_investissement c
 WHERE @ok AND c.investisseur_id = @waqf_investisseur AND c.id <> @waqf_compte
   AND NOT EXISTS (SELECT 1 FROM ecritures_compte_financier e WHERE e.compte_id = c.id)
   AND NOT EXISTS (SELECT 1 FROM achats_actions a WHERE a.compte_id = c.id)
   AND NOT EXISTS (SELECT 1 FROM dividendes d WHERE d.compte_id = c.id)
   AND NOT EXISTS (SELECT 1 FROM radiations r WHERE r.compte_id = c.id)
   AND NOT EXISTS (SELECT 1 FROM dons d WHERE d.compte_source_id = c.id OR d.compte_destinataire_id = c.id);

-- Le compte waqf doit être ouvert avant son premier mouvement.
UPDATE comptes_investissement
   SET date_ouverture = (SELECT MIN(date_ecriture) FROM ecritures_compte_financier WHERE compte_id = @waqf_compte)
 WHERE @ok AND id = @waqf_compte
   AND date_ouverture > (SELECT MIN(date_ecriture) FROM ecritures_compte_financier WHERE compte_id = @waqf_compte);

INSERT INTO audit_logs (user_id, action, entite, entite_id, donnees_avant, donnees_apres, ip_address, created_at)
SELECT NULL, 'modification', 'compte_investissement', @waqf_compte,
       JSON_OBJECT('comptes', @numeros, 'solde_compte_waqf', @solde_waqf_avant),
       JSON_OBJECT(
           'operation', 'comptes du Waqf réunis sur son compte waqf (règle du 19/12/2026)',
           'ecritures_deplacees', @ecritures,
           'montant', @montant,
           'dont_dividendes', @dividendes,
           'dons_deplaces', @dons,
           'actions_reinvesties', @reinvesties
       ),
       '127.0.0.1', NOW()
 WHERE @ok;


-- ---- Le verdict (un seul tableau) ----------------------------------------

SELECT
    DATABASE() AS base,
    (SELECT numero_compte FROM comptes_investissement WHERE id = @waqf_compte) AS compte_du_waqf,
    CASE
        WHEN @waqf_compte IS NULL THEN 'Waqf introuvable : rien fait'
        WHEN @ecritures = 0 AND @dons = 0 THEN 'Rien à réunir'
        WHEN @inattendu > 0 THEN 'Un autre compte porte achats, radiations ou dividendes : rien fait'
        WHEN @ecarts > 0 THEN 'Soldes du Waqf déjà incohérents : rien fait'
        WHEN @bloquants > 0 THEN 'Aurait changé un réinvestissement passé : rien fait'
        ELSE 'Fait'
    END AS verdict,
    @numeros AS comptes_reunis,
    @ecritures AS ecritures_deplacees,
    @dividendes AS dont_dividendes,
    @montant AS montant_total,
    @dons AS dons_deplaces,
    @solde_waqf_avant AS solde_waqf_avant,
    @reinvesties AS actions_reinvesties,
    (SELECT solde_apres FROM ecritures_compte_financier WHERE compte_id = @waqf_compte ORDER BY id DESC LIMIT 1) AS solde_waqf_apres,
    (SELECT COUNT(*) FROM comptes_investissement WHERE investisseur_id = @waqf_investisseur) AS comptes_du_waqf_restants;
