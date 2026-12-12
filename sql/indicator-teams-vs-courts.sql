-- `indicator_id` ouvre l'écran de correction filtré sur ces lignes (#312, #409).
-- Inscriptions - Terrains vs Equipes (alerte) : les clubs qui inscrivent plus
-- d'équipes que leurs terrains ne peuvent en recevoir.
--
-- Capacité d'un club : pour chacun de ses gymnases, créneaux distincts
-- (jour + heure) × terrains du gymnase, sommés, puis × 2 : un terrain sur un
-- créneau reçoit deux équipes, une semaine sur deux.
-- Une demande refusée ne compte ni comme équipe, ni comme créneau.
--
-- Championnats (m, f, mo) et coupes ne se chevauchent pas dans le calendrier :
-- un même créneau sert aux deux, à des périodes différentes. Équipes et
-- créneaux se comptent donc séparément pour chaque calendrier (#546), et un
-- club peut apparaître sur deux lignes.
WITH demandes AS (SELECT r.*,
                         IF(comp.code_competition IN ('m', 'f', 'mo'), 'Championnats', 'Coupes') AS calendrier
                  FROM register r
                           JOIN competitions comp ON comp.id = r.id_competition
                  WHERE r.status <> 'REFUSED'),
     creneaux AS (SELECT d.id_club, d.calendrier, d.id_court_1 AS id_gymnase, d.day_court_1 AS jour, d.hour_court_1 AS heure
                  FROM demandes d
                  WHERE d.id_court_1 IS NOT NULL
                    AND d.day_court_1 IS NOT NULL
                    AND d.hour_court_1 IS NOT NULL
                  UNION
                  SELECT d.id_club, d.calendrier, d.id_court_2, d.day_court_2, d.hour_court_2
                  FROM demandes d
                  WHERE d.id_court_2 IS NOT NULL
                    AND d.day_court_2 IS NOT NULL
                    AND d.hour_court_2 IS NOT NULL),
     gymnases AS (SELECT cr.id_club, cr.calendrier, g.nom AS nom_gymnase, COUNT(*) AS creneaux, MAX(g.nb_terrain) AS nb_terrain
                  FROM creneaux cr
                           JOIN gymnase g ON g.id = cr.id_gymnase
                  GROUP BY cr.id_club, cr.calendrier, g.id, g.nom),
     capacites AS (SELECT id_club,
                          calendrier,
                          COUNT(*)                   AS nombre_gymnases_utilises,
                          SUM(creneaux * nb_terrain) AS terrains_par_semaine,
                          GROUP_CONCAT(CONCAT(nom_gymnase, ': ', creneaux, ' créneaux × ', nb_terrain, ' terrains = ',
                                              creneaux * nb_terrain)
                                       ORDER BY nom_gymnase SEPARATOR ' | ') AS detail_gymnases
                   FROM gymnases
                   GROUP BY id_club, calendrier),
     inscrites AS (SELECT id_club, calendrier, COUNT(*) AS nombre_equipes_inscrites, GROUP_CONCAT(id) AS demandes
                   FROM demandes
                   GROUP BY id_club, calendrier)
SELECT i.demandes                                                                    AS indicator_id,
       c.nom                                                                         AS club_nom,
       i.calendrier,
       i.nombre_equipes_inscrites,
       COALESCE(k.terrains_par_semaine, 0) * 2                                       AS nombre_max_equipes_autorisees,
       i.nombre_equipes_inscrites - COALESCE(k.terrains_par_semaine, 0) * 2          AS equipes_en_trop,
       COALESCE(k.nombre_gymnases_utilises, 0)                                       AS nombre_gymnases_utilises,
       COALESCE(k.terrains_par_semaine, 0)                                           AS terrains_par_semaine,
       k.detail_gymnases
FROM inscrites i
         JOIN clubs c ON c.id = i.id_club
         LEFT JOIN capacites k ON k.id_club = i.id_club AND k.calendrier = i.calendrier
WHERE i.nombre_equipes_inscrites > COALESCE(k.terrains_par_semaine, 0) * 2
ORDER BY equipes_en_trop DESC, c.nom, i.calendrier
