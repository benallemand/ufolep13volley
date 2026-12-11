-- Matchs passés et non certifiés à qui il manque une signature (fiche équipe,
-- feuille de match) ou un sondage.
--
-- Deux usages (issue #538) :
--  - rappels à J+3 et J+6 (cron quotidien), avant la date limite ;
--  - rappel du lundi (cron hebdomadaire), une fois la date limite passée.
-- Date limite : horaire du match (créneau de l'équipe qui reçoit, sinon fin
-- de journée) + N jours, comme le relevé des feuilles non signées
-- (`unsigned_match_sheets.sql`).
-- Paramètre : délai en jours (MatchPenalty::UNSIGNED_SHEET_DELAY_DAYS).
SELECT t.*,
       EXISTS(SELECT 1 FROM match_reminders r WHERE r.id_match = t.id_match AND r.step = 3) AS is_reminded_3,
       EXISTS(SELECT 1 FROM match_reminders r WHERE r.id_match = t.id_match AND r.step = 6) AS is_reminded_6
FROM (SELECT m.id_match,
             m.code_match,
             m.code_competition,
             m.equipe_dom,
             m.equipe_ext,
             m.date_reception,
             m.heure_reception,
             DATEDIFF(CURRENT_DATE, STR_TO_DATE(m.date_reception, '%d/%m/%Y')) AS days_since_match,
             STR_TO_DATE(CONCAT(m.date_reception, ' ', COALESCE(NULLIF(m.heure_reception, ''), '23:59')),
                         '%d/%m/%Y %H:%i') + INTERVAL ? DAY < NOW() AS is_deadline_passed,
             -- Forfait, reconnu comme sur la page du match (`utils/signatureSteps.js`) :
             -- `is_forfait` ne vaut 1 qu'une fois les deux feuilles signées ; avant,
             -- c'est un score saisi sans aucune fiche équipe signée (#344).
             (m.is_forfait = 1 OR (m.is_match_score_filled = 1 AND m.is_sign_team_dom = 0 AND m.is_sign_team_ext = 0))
                 AS is_forfeit,
             -- liens vers l'étape concernée de la page de match unique (#490) ;
             -- pas de fiche équipe pour un forfait
             CASE
                 WHEN m.is_forfait = 1 OR (m.is_match_score_filled = 1 AND m.is_sign_team_dom = 0 AND m.is_sign_team_ext = 0)
                     THEN 'sans objet (forfait)'
                 WHEN m.is_sign_team_dom = 0
                     THEN CONCAT('<a href=\'https://www.ufolep13volley.org/match.html?id_match=', m.id_match, '#presents\'>non signée</a>')
                 ELSE 'ok' END AS is_sign_team_dom,
             CASE
                 WHEN m.is_forfait = 1 OR (m.is_match_score_filled = 1 AND m.is_sign_team_dom = 0 AND m.is_sign_team_ext = 0)
                     THEN 'sans objet (forfait)'
                 WHEN m.is_sign_team_ext = 0
                     THEN CONCAT('<a href=\'https://www.ufolep13volley.org/match.html?id_match=', m.id_match, '#presents\'>non signée</a>')
                 ELSE 'ok' END AS is_sign_team_ext,
             IF(m.is_sign_match_dom = 0,
                CONCAT('<a href=\'https://www.ufolep13volley.org/match.html?id_match=', m.id_match, '#feuille\'>non signée</a>'),
                'ok') AS is_sign_match_dom,
             IF(m.is_sign_match_ext = 0,
                CONCAT('<a href=\'https://www.ufolep13volley.org/match.html?id_match=', m.id_match, '#feuille\'>non signée</a>'),
                'ok') AS is_sign_match_ext,
             IF(m.is_survey_filled_dom = 0,
                CONCAT('<a href=\'https://www.ufolep13volley.org/match.html?id_match=', m.id_match, '#sondage\'>non rempli</a>'),
                'ok') AS is_survey_filled_dom,
             IF(m.is_survey_filled_ext = 0,
                CONCAT('<a href=\'https://www.ufolep13volley.org/match.html?id_match=', m.id_match, '#sondage\'>non rempli</a>'),
                'ok') AS is_survey_filled_ext,
             m.email_dom,
             m.email_ext
      FROM matchs_view m
      WHERE m.match_status = 'CONFIRMED'
        AND STR_TO_DATE(m.date_reception, '%d/%m/%Y') < CURRENT_DATE
        AND IF(m.is_forfait = 1 OR (m.is_match_score_filled = 1 AND m.is_sign_team_dom = 0 AND m.is_sign_team_ext = 0),
               -- forfait : seule la feuille de match est exigée
               m.is_sign_match_dom + m.is_sign_match_ext < 2,
               m.is_sign_team_dom +
               m.is_sign_team_ext +
               m.is_sign_match_dom +
               m.is_sign_match_ext +
               m.is_survey_filled_dom +
               m.is_survey_filled_ext < 6)
        AND m.certif = 0) t
ORDER BY STR_TO_DATE(t.date_reception, '%d/%m/%Y'), t.code_match
