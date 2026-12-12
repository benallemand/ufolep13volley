<?php
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/UfolepTestCase.php';
require_once __DIR__ . '/../classes/Court.php';

/**
 * #542 — un responsable de club ajoute son gymnase depuis le formulaire
 * d'inscription : adresse complète, pas de doublon d'un gymnase connu.
 *
 * Données de test : villes « Issue542… », codes postaux 9954x et coordonnées
 * au large du golfe de Guinée, loin de tout gymnase réel.
 */
class GymnasiumCreationTest extends UfolepTestCase
{
    private Court $court;

    protected function setUp(): void
    {
        parent::setUp();
        $this->court = new Court();
        $this->delete_test_data();
    }

    protected function tearDown(): void
    {
        $this->delete_test_data();
        parent::tearDown();
    }

    private function delete_test_data(): void
    {
        $this->sql->execute("DELETE FROM gymnase WHERE ville LIKE 'Issue542%'");
    }

    private function create(array $overrides = []): array
    {
        $params = array_merge(array(
            'nom' => 'Gymnase Issue542',
            'adresse' => '12 avenue des Tests',
            'code_postal' => '99542',
            'ville' => 'Issue542ville',
            'gps' => '1.000000, 2.000000',
            'data_es_id' => 'E004I999990001',
        ), $overrides);
        return $this->court->createGymnasiumForMyClub(...$params);
    }

    private function gymnasium(int $id): array
    {
        return $this->sql->execute("SELECT * FROM gymnase WHERE id = $id")[0];
    }

    public function test_club_leader_adds_a_complete_gymnasium()
    {
        $this->connect_as_club_leader(1);
        $result = $this->create();

        $this->assertSame('Issue542ville - Gymnase Issue542 - 12 avenue des Tests', $result['report']['full_name']);
        $gymnasium = $this->gymnasium($result['report']['id']);
        $this->assertSame('Gymnase Issue542', $gymnasium['nom']);
        $this->assertEquals(99542, $gymnasium['code_postal']);
        $this->assertSame('1,2', $gymnasium['gps'], 'GPS normalisé en « latitude,longitude »');
        $this->assertEquals(1, $gymnasium['nb_terrain'], 'la commission vérifie ensuite le nombre de terrains');
        $this->assertStringContainsString('E004I999990001', $gymnasium['remarques']);
    }

    public function test_gps_is_optional()
    {
        $this->connect_as_club_leader(1);
        $result = $this->create(['gps' => '', 'data_es_id' => '']);
        $this->assertNull($this->gymnasium($result['report']['id'])['gps']);
    }

    public function test_address_must_be_complete()
    {
        $this->connect_as_club_leader(1);
        $this->expectExceptionMessage("Adresse du gymnase incomplète : le nom, l'adresse, le code postal et la ville sont obligatoires.");
        $this->create(['adresse' => '  ']);
    }

    public function test_postal_code_has_five_digits()
    {
        $this->connect_as_club_leader(1);
        $this->expectExceptionMessage("Code postal invalide : 5 chiffres attendus.");
        $this->create(['code_postal' => '1300']);
    }

    public function test_gps_must_be_coordinates()
    {
        $this->connect_as_club_leader(1);
        $this->expectExceptionMessage("Coordonnées GPS invalides");
        $this->create(['gps' => 'près de la mairie']);
    }

    public function test_same_name_in_the_same_town_is_a_duplicate()
    {
        $this->connect_as_club_leader(1);
        $this->create();
        $this->expectExceptionCode(409);
        $this->expectExceptionMessage("Ce gymnase existe déjà : Issue542ville - Gymnase Issue542 - 12 avenue des Tests.");
        // casse, accents et mot « gymnase » ne font pas un autre gymnase
        $this->create(['nom' => 'SALLE ISSUE542', 'adresse' => 'ailleurs', 'gps' => '', 'ville' => 'ISSUE542VILLE']);
    }

    public function test_same_address_in_the_same_town_is_a_duplicate()
    {
        $this->connect_as_club_leader(1);
        $this->create();
        $this->expectExceptionCode(409);
        $this->create(['nom' => 'Halle des sports', 'adresse' => '12 AV DES TESTS', 'gps' => '']);
    }

    public function test_same_place_is_a_duplicate()
    {
        $this->connect_as_club_leader(1);
        $this->create();
        $this->expectExceptionCode(409);
        // ~11 m plus loin, autre nom, autre ville saisie
        $this->create(['nom' => 'Autre nom', 'adresse' => 'Autre adresse', 'code_postal' => '99543',
            'ville' => 'Issue542autre', 'gps' => '1.0001,2.0000']);
    }

    public function test_same_name_in_another_town_is_another_gymnasium()
    {
        $this->connect_as_club_leader(1);
        $this->create();
        $result = $this->create(['code_postal' => '99543', 'ville' => 'Issue542autre', 'gps' => '1.5,2.5']);
        $this->assertNotEmpty($result['report']['id']);
    }

    public function test_simple_team_leader_cannot_add_a_gymnasium()
    {
        $this->connect_as_team_leader(1);
        $this->expectExceptionCode(403);
        $this->create();
    }

    public function test_distance_in_meters()
    {
        // un millième de degré de latitude ≈ 111 m
        $this->assertEqualsWithDelta(111.2, Court::distance_in_meters(array(43.0, 5.0), array(43.001, 5.0)), 0.5);
        $this->assertNull(Court::parse_gps('91,5'));
        $this->assertSame(array(43.52, 5.44), Court::parse_gps(' 43.52 , 5.44 '));
    }
}
