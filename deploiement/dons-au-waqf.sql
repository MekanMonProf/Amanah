-- --------------------------------------------------------------------------
-- Dons au Waqf Dolel Xamxam : reçus en actions waqf
-- (règle de gestion du 19/12/2026)
--
-- Tout don d'actions fait au Waqf, commercial ou waqf, est reçu sur son compte
-- waqf. Ce script reprend les dons d'actions déjà faits au Waqf et arrivés sur
-- un autre de ses comptes : ils passent sur son compte waqf, tous, même ceux
-- dont les mois ont déjà été distribués (décision du 19/12/2026). Les
-- dividendes déjà versés sur ces actions restent tels quels.
--
-- Les dons d'ARGENT (solde) au Waqf ne sont pas déplacés : leurs écritures
-- financières ne se déplacent pas sans reprendre les soldes. Le tableau final
-- les compte ; s'il en signale, ils se traiteront à part.
--
-- MODE D'EMPLOI
--   1. phpMyAdmin → colonne de GAUCHE → la base de l'application
--      (waqfdole_gestionactionnaires_bd).
--   2. Onglet SQL → coller tout ce fichier → Exécuter.
--   3. Un seul tableau s'affiche à la fin : envoyez-en la capture.
--
-- Il se relance sans dommage : un don déjà sur le compte waqf n'est plus touché.
-- --------------------------------------------------------------------------

SET NAMES utf8mb4;

SET @waqf_investisseur := (SELECT id FROM investisseurs
                            WHERE nom = 'Waqf Dolel Xamxam' AND type_personne = 'morale'
                            ORDER BY id LIMIT 1);
SET @waqf_compte := (SELECT id FROM comptes_investissement
                      WHERE investisseur_id = @waqf_investisseur AND categorie = 'waqf'
                      ORDER BY id LIMIT 1);

SET @a_deplacer := (SELECT COUNT(*) FROM dons d
                     JOIN comptes_investissement c ON c.id = d.compte_destinataire_id
                    WHERE c.investisseur_id = @waqf_investisseur
                      AND d.compte_destinataire_id <> @waqf_compte
                      AND d.type_don = 'actions');

SET @actions := (SELECT COALESCE(SUM(d.nombre_actions), 0) FROM dons d
                  JOIN comptes_investissement c ON c.id = d.compte_destinataire_id
                 WHERE c.investisseur_id = @waqf_investisseur
                   AND d.compte_destinataire_id <> @waqf_compte
                   AND d.type_don = 'actions');

SET @numeros := (SELECT GROUP_CONCAT(DISTINCT c.numero_compte ORDER BY c.numero_compte SEPARATOR ', ')
                   FROM dons d
                   JOIN comptes_investissement c ON c.id = d.compte_destinataire_id
                  WHERE c.investisseur_id = @waqf_investisseur
                    AND d.compte_destinataire_id <> @waqf_compte
                    AND d.type_don = 'actions');

UPDATE dons d
  JOIN comptes_investissement c ON c.id = d.compte_destinataire_id
   SET d.compte_destinataire_id = @waqf_compte,
       d.updated_at = NOW()
 WHERE @waqf_compte IS NOT NULL
   AND c.investisseur_id = @waqf_investisseur
   AND d.compte_destinataire_id <> @waqf_compte
   AND d.type_don = 'actions';

-- Compté plutôt que ROW_COUNT() : phpMyAdmin glisse ses propres requêtes
-- entre deux instructions.
SET @restants := (SELECT COUNT(*) FROM dons d
                   JOIN comptes_investissement c ON c.id = d.compte_destinataire_id
                  WHERE c.investisseur_id = @waqf_investisseur
                    AND d.compte_destinataire_id <> @waqf_compte
                    AND d.type_don = 'actions');
SET @deplaces := @a_deplacer - @restants;

-- Le compte waqf doit être ouvert avant le premier don qu'il reçoit.
UPDATE comptes_investissement
   SET date_ouverture = (SELECT MIN(date_don) FROM dons WHERE compte_destinataire_id = @waqf_compte)
 WHERE id = @waqf_compte
   AND date_ouverture > (SELECT MIN(date_don) FROM dons WHERE compte_destinataire_id = @waqf_compte);

INSERT INTO audit_logs (user_id, action, entite, entite_id, donnees_avant, donnees_apres, ip_address, created_at)
SELECT NULL, 'modification', 'compte_investissement', @waqf_compte,
       JSON_OBJECT('comptes', @numeros),
       JSON_OBJECT(
           'operation', 'dons au Waqf repris sur son compte waqf (règle du 19/12/2026)',
           'dons_deplaces', @deplaces,
           'actions', @actions
       ),
       '127.0.0.1', NOW()
 WHERE @deplaces > 0;


-- ---- Le verdict (un seul tableau) ----------------------------------------

SELECT
    DATABASE() AS base,
    (SELECT numero_compte FROM comptes_investissement WHERE id = @waqf_compte) AS compte_du_waqf,
    (SELECT GROUP_CONCAT(numero_compte ORDER BY numero_compte SEPARATOR ', ')
       FROM comptes_investissement
      WHERE investisseur_id = @waqf_investisseur AND id <> @waqf_compte) AS autres_comptes_du_waqf,
    @deplaces AS dons_deplaces,
    @actions AS actions_deplacees,
    @numeros AS venus_de,
    @restants AS dons_actions_restants,
    (SELECT COUNT(*) FROM dons d
       JOIN comptes_investissement c ON c.id = d.compte_destinataire_id
      WHERE c.investisseur_id = @waqf_investisseur
        AND d.compte_destinataire_id <> @waqf_compte
        AND d.type_don = 'solde') AS dons_argent_hors_compte_waqf,
    (SELECT COUNT(*) FROM dons WHERE compte_destinataire_id = @waqf_compte AND type_don = 'actions') AS dons_recus_compte_waqf;
