-- ============================================================================
-- Blocage de 23 dividendes anciens que la répartition paierait à tort
--
-- Chaque distribution rejoue tout l'historique des barèmes : un compte à qui
-- manque le dividende d'un mois passé le reçoit. Au 31/12/2026, la répartition
-- de septembre 2026 aurait ainsi payé des mois de 2025 et 2026 que le classeur
-- n'a jamais versés :
--
--   A0017-COM   avril 2025 -> août 2026   son capital entier est sorti le
--               (17 mois, 54 401 CFA)      01/04/2025 (R003, 80 actions) ; la
--                                          règle de sortie lui paierait avril,
--                                          puis chaque mois les actions rachetées
--   A0017-WAQF  avril 2025 (1 757 CFA)    radiation au 31/03/2025
--   A0085-COM   août, sept. 2025          classeur contradictoire, laissé tel
--               (2 012 CFA)                quel sur décision du propriétaire
--   A0192-COM   août -> oct. 2025         aucun dividende versé en 2025
--               (3 016 CFA)
--
-- Le script enregistre chacun de ces mois comme un dividende ANNULÉ, à
-- 0 action et 0 CFA. Rien n'est crédité, aucune écriture n'est créée, et la
-- distribution ne cherche plus à les payer.
--
-- Il ne touche qu'aux mois qui n'ont encore aucun dividende : relancé, il
-- ne fait rien.
--
-- À lancer dans phpMyAdmin, onglet SQL, sur waqfdole_gestionactionnaires_bd,
-- AVANT la répartition de septembre 2026.
-- ============================================================================

SELECT DATABASE() AS base_utilisee;

DROP TEMPORARY TABLE IF EXISTS a_bloquer;
CREATE TEMPORARY TABLE a_bloquer (numero_compte VARCHAR(30), periode DATE);

INSERT INTO a_bloquer VALUES
  ('A0017-COM', '2025-04-01'), ('A0017-COM', '2025-05-01'), ('A0017-COM', '2025-06-01'),
  ('A0017-COM', '2025-07-01'), ('A0017-COM', '2025-08-01'), ('A0017-COM', '2025-09-01'),
  ('A0017-COM', '2025-10-01'), ('A0017-COM', '2025-11-01'), ('A0017-COM', '2025-12-01'),
  ('A0017-COM', '2026-01-01'), ('A0017-COM', '2026-02-01'), ('A0017-COM', '2026-03-01'),
  ('A0017-COM', '2026-04-01'), ('A0017-COM', '2026-05-01'), ('A0017-COM', '2026-06-01'),
  ('A0017-COM', '2026-07-01'), ('A0017-COM', '2026-08-01'),
  ('A0017-WAQF', '2025-04-01'),
  ('A0085-COM', '2025-08-01'), ('A0085-COM', '2025-09-01'),
  ('A0192-COM', '2025-08-01'), ('A0192-COM', '2025-09-01'), ('A0192-COM', '2025-10-01');

SET @deja := (SELECT COUNT(*) FROM a_bloquer b
               JOIN comptes_investissement c ON c.numero_compte = b.numero_compte
               JOIN dividendes d ON d.compte_id = c.id AND d.periode = b.periode);

START TRANSACTION;

INSERT INTO dividendes (compte_id, periode, nombre_actions, benefice_par_action, montant_calcule, statut, created_at, updated_at)
SELECT c.id, b.periode, 0, COALESCE(br.benefice_par_action, 0), 0.00, 'annule', NOW(), NOW()
  FROM a_bloquer b
  JOIN comptes_investissement c ON c.numero_compte = b.numero_compte
  LEFT JOIN baremes_dividendes br ON br.periode = b.periode AND br.categorie = c.categorie
 WHERE NOT EXISTS (SELECT 1 FROM dividendes d WHERE d.compte_id = c.id AND d.periode = b.periode);

-- Compté après coup, pas par ROW_COUNT() : phpMyAdmin glisse ses propres
-- requêtes entre les nôtres, et ROW_COUNT() y rend alors 0.
SET @bloques := (SELECT COUNT(*) FROM a_bloquer b
                  JOIN comptes_investissement c ON c.numero_compte = b.numero_compte
                  JOIN dividendes d ON d.compte_id = c.id AND d.periode = b.periode) - @deja;

INSERT INTO audit_logs (user_id, action, entite, entite_id, donnees_avant, donnees_apres, ip_address, created_at)
SELECT NULL, 'blocage', 'dividende', NULL, NULL,
       JSON_OBJECT('operation', 'dividendes anciens enregistrés comme annulés, à 0 CFA',
                   'motif', 'la distribution les aurait payés au titre du rattrapage ; le classeur ne les a jamais versés',
                   'comptes', 'A0017-COM (avril 2025 à août 2026), A0017-WAQF (avril 2025), A0085-COM (août-sept. 2025), A0192-COM (août-oct. 2025)',
                   'dividendes_bloques', @bloques),
       '127.0.0.1', NOW()
 WHERE @bloques > 0;

COMMIT;

SELECT CASE
         WHEN @bloques = 23 THEN 'FAIT : 23 dividendes anciens bloqués'
         WHEN @bloques = 0 AND @deja = 23 THEN 'RIEN FAIT : déjà bloqués'
         ELSE CONCAT('À VÉRIFIER : ', @bloques, ' bloqué(s), ', @deja, ' existai(en)t déjà — me prévenir')
       END AS verdict,
       (SELECT COUNT(*) FROM a_bloquer b
          JOIN comptes_investissement c ON c.numero_compte = b.numero_compte
          JOIN dividendes d ON d.compte_id = c.id AND d.periode = b.periode
         WHERE d.statut = 'annule') AS annules_en_place;

DROP TEMPORARY TABLE IF EXISTS a_bloquer;
