-- ============================================================================
-- Nettoyage du compte A0092-WAQF (CAMARA, investisseur A0092)
--
-- Motif : le compte n'a été ouvert que pour un achat fictif de 297 actions
-- (ACH-628-W, 01/03/2026), déjà supprimé à la main. Les dividendes calculés
-- sur ces actions, les réinvestissements qu'ils ont payés (78 actions) et
-- leurs écritures (solde 21 613 CFA) sont restés. Rien sur ce compte n'est réel.
--
-- Le script retire tout le contenu du compte, puis le compte lui-même,
-- et laisse une trace dans le journal d'audit.
--
-- GARDE-FOU : il ne fait rien si le compte porte un achat autre qu'un
-- réinvestissement, une radiation ou un don. Le compte A0092-COM n'est
-- pas touché.
--
-- À lancer dans phpMyAdmin, onglet SQL, sur waqfdole_gestionactionnaires_bd.
-- ============================================================================

SELECT DATABASE() AS base_utilisee;

SET @compte := (SELECT id FROM comptes_investissement
                 WHERE numero_compte = 'A0092-WAQF' AND categorie = 'waqf');

SET @achats_reels := (SELECT COUNT(*) FROM achats_actions
                       WHERE compte_id = @compte AND type_achat <> 'benefice');
SET @radiations   := (SELECT COUNT(*) FROM radiations WHERE compte_id = @compte);
SET @dons         := (SELECT COUNT(*) FROM dons
                       WHERE compte_source_id = @compte OR compte_destinataire_id = @compte);

SET @ok := (@compte IS NOT NULL AND @achats_reels = 0 AND @radiations = 0 AND @dons = 0);

-- Ce qui va être retiré
SELECT @compte AS compte_id,
       @ok AS feu_vert,
       (SELECT COUNT(*) FROM dividendes WHERE compte_id = @compte) AS dividendes,
       (SELECT COUNT(*) FROM achats_actions WHERE compte_id = @compte) AS reinvestissements,
       (SELECT COALESCE(SUM(nombre_actions), 0) FROM achats_actions WHERE compte_id = @compte) AS actions,
       (SELECT COUNT(*) FROM ecritures_compte_financier WHERE compte_id = @compte) AS ecritures,
       @achats_reels AS achats_reels, @radiations AS radiations, @dons AS dons;

SET @nb_dividendes := (SELECT COUNT(*) FROM dividendes WHERE compte_id = @compte);
SET @nb_achats     := (SELECT COUNT(*) FROM achats_actions WHERE compte_id = @compte);
SET @nb_actions    := (SELECT COALESCE(SUM(nombre_actions), 0) FROM achats_actions WHERE compte_id = @compte);
SET @nb_ecritures  := (SELECT COUNT(*) FROM ecritures_compte_financier WHERE compte_id = @compte);
SET @solde         := (SELECT solde_apres FROM ecritures_compte_financier
                        WHERE compte_id = @compte ORDER BY date_ecriture DESC, id DESC LIMIT 1);

START TRANSACTION;

DELETE FROM ecritures_compte_financier WHERE @ok = 1 AND compte_id = @compte;
DELETE FROM dividendes                 WHERE @ok = 1 AND compte_id = @compte;
DELETE FROM achats_actions             WHERE @ok = 1 AND compte_id = @compte;
DELETE FROM comptes_investissement     WHERE @ok = 1 AND id = @compte;

INSERT INTO audit_logs (user_id, action, entite, entite_id, donnees_avant, donnees_apres, ip_address, created_at)
SELECT NULL, 'nettoyage', 'compte', @compte, NULL,
       JSON_OBJECT(
           'operation', 'suppression d''un compte waqf né d''un achat fictif',
           'compte', 'A0092-WAQF',
           'motif', 'achat ACH-628-W de 297 actions inexistant ; dividendes et réinvestissements calculés dessus',
           'dividendes_supprimes', @nb_dividendes,
           'reinvestissements_supprimes', @nb_achats,
           'actions_retirees', @nb_actions,
           'ecritures_supprimees', @nb_ecritures,
           'solde_annule', @solde
       ),
       '127.0.0.1', NOW()
 WHERE @ok = 1;

COMMIT;

-- Verdict
SELECT CASE
         WHEN @compte IS NULL THEN 'RIEN FAIT : compte A0092-WAQF introuvable (déjà nettoyé ?)'
         WHEN @ok = 0 THEN 'RIEN FAIT : le compte porte un achat réel, une radiation ou un don'
         WHEN EXISTS (SELECT 1 FROM comptes_investissement WHERE id = @compte) THEN 'ÉCHEC : le compte est toujours là'
         ELSE CONCAT('FAIT : compte retiré (', @nb_dividendes, ' dividendes, ', @nb_achats,
                     ' réinvestissements / ', @nb_actions, ' actions, ', @nb_ecritures, ' écritures)')
       END AS verdict,
       (SELECT GROUP_CONCAT(numero_compte) FROM comptes_investissement
         WHERE numero_compte LIKE 'A0092-%') AS comptes_restants_a0092;
