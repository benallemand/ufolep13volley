<?php
/**
 * Issue #249 — nettoyage des données E2E d'inscription (inclus par le setup
 * et le teardown). Suppose $sql (SqlManager) défini par l'appelant.
 */
$sql->execute("DELETE FROM emails WHERE to_email LIKE 'e2e_reg_%@ufolep.test'");
$sql->execute("DELETE FROM register WHERE new_team_name LIKE 'E2E Reg Team%'");
$sql->execute("DELETE FROM users_clubs WHERE user_id IN (SELECT id FROM comptes_acces WHERE email = 'e2e_reg_club@ufolep.test')");
$sql->execute("DELETE FROM comptes_acces WHERE email = 'e2e_reg_club@ufolep.test'");
$sql->execute("DELETE FROM joueur_equipe WHERE id_equipe IN (SELECT id_equipe FROM equipes WHERE code_competition = 'zz')");
$sql->execute("DELETE FROM joueurs WHERE nom = 'REGLEADER'");
$sql->execute("DELETE FROM creneau WHERE id_equipe IN (SELECT id_equipe FROM equipes WHERE code_competition = 'zz')");
$sql->execute("DELETE FROM equipes WHERE code_competition = 'zz'");
$sql->execute("DELETE FROM gymnase WHERE nom = 'E2E Reg Gym'");
// #542 : gymnases ajoutés par le club pendant le parcours
$sql->execute("DELETE FROM gymnase WHERE ville = 'E2E Regville'");
$sql->execute("DELETE FROM clubs WHERE nom = 'E2E Reg Club'");
$sql->execute("DELETE FROM competitions WHERE code_competition = 'zz'");
