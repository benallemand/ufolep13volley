<?php
require_once __DIR__ . '/Generic.php';

class Court extends Generic
{

    public function __construct()
    {
        parent::__construct();
        $this->table_name = 'gymnase';
    }

    public function getGymnasiums()
    {
        $sql = "SELECT 
        id, 
        nom, 
        adresse, 
        code_postal, 
        ville, 
        gps, 
        CONCAT(ville, ' - ', nom, ' - ', adresse) AS full_name,
        nb_terrain,
        remarques
        FROM gymnase
        ORDER BY ville, nom, adresse";
        return $this->sql_manager->execute($sql);
    }


    /**
     * @param $inputs
     * @throws Exception
     */
    public function save($inputs)
    {
        $bindings = array();
        if (empty($inputs['id'])) {
            $sql = "INSERT INTO";
        } else {
            $sql = "UPDATE";
        }
        $sql .= " $this->table_name SET ";
        foreach ($inputs as $key => $value) {
            switch ($key) {
                case 'id':
                    break;
                case 'code_postal':
                case 'nb_terrain':
                    $bindings[] = array(
                        'type' => 'i',
                        'value' => $value
                    );
                    $sql .= "$key = ?,";
                    break;
                default:
                    $bindings[] = array(
                        'type' => 's',
                        'value' => $value
                    );
                    $sql .= "$key = ?,";
                    break;
            }
        }
        $sql = trim($sql, ',');
        if (!empty($inputs['id'])) {
            $bindings[] = array(
                'type' => 'i',
                'value' => $inputs['id']
            );
            $sql .= " WHERE id = ?";
        }
        $before = $this->row_before($inputs['id'] ?? null);
        $id = $this->sql_manager->execute($sql, $bindings);
        $activity = $this->build_activity("Gymnase " . $inputs['nom'], $before, $inputs);
        if ($activity !== null) {
            $this->addActivity($activity);
        }
        return empty($inputs['id']) ? (int)$id : (int)$inputs['id'];
    }

    /**
     * Gymnase ajouté par un responsable de club depuis le formulaire
     * d'inscription, quand son gymnase n'est pas dans la liste (#542).
     *
     * L'adresse doit être complète (nom, adresse, code postal, ville) et le
     * gymnase ne doit pas déjà exister : même nom ou même adresse dans la même
     * ville, ou mêmes coordonnées GPS (moins de 30 m). Le formulaire propose les
     * équipements du recensement public (Data ES), qui remplissent aussi le GPS.
     * La commission vérifie ensuite le nombre de terrains (1 par défaut).
     *
     * @return array compte rendu : l'id et le libellé du gymnase créé
     * @throws Exception
     */
    public function createGymnasiumForMyClub($nom, $adresse, $code_postal, $ville, $gps = null, $data_es_id = null): array
    {
        if (!UserManager::isClubLeader() && !UserManager::isAdmin()) {
            throw new Exception("Seuls les responsables de club peuvent ajouter un gymnase !", 403);
        }
        $nom = trim((string)$nom);
        $adresse = trim((string)$adresse);
        $code_postal = trim((string)$code_postal);
        $ville = trim((string)$ville);
        $gps = trim((string)$gps);
        if ($nom === '' || $adresse === '' || $code_postal === '' || $ville === '') {
            throw new Exception("Adresse du gymnase incomplète : le nom, l'adresse, le code postal et la ville sont obligatoires.", 400);
        }
        if (!preg_match('/^\d{5}$/', $code_postal)) {
            throw new Exception("Code postal invalide : 5 chiffres attendus.", 400);
        }
        if ($gps !== '') {
            $coordinates = self::parse_gps($gps);
            if ($coordinates === null) {
                throw new Exception("Coordonnées GPS invalides : « latitude,longitude » attendu.", 400);
            }
            // 6 décimales (~10 cm) : tient dans la colonne (20 caractères)
            $gps = round($coordinates[0], 6) . ',' . round($coordinates[1], 6);
        }
        $existing = $this->find_existing_gymnasium($nom, $adresse, $code_postal, $ville, $gps);
        if ($existing !== null) {
            throw new Exception("Ce gymnase existe déjà : " . $existing['full_name'] . ". Sélectionnez-le dans la liste.", 409);
        }
        $remarques = "Ajouté par un responsable de club lors d'une inscription : nombre de terrains à vérifier.";
        $data_es_id = trim((string)$data_es_id);
        if ($data_es_id !== '' && preg_match('/^[A-Z0-9]{1,30}$/', $data_es_id)) {
            $remarques .= " Recensement des équipements sportifs : $data_es_id.";
        }
        $id = $this->save(array(
            'nom' => $nom,
            'adresse' => $adresse,
            'code_postal' => $code_postal,
            'ville' => $ville,
            'gps' => $gps === '' ? null : $gps,
            'nb_terrain' => 1,
            'remarques' => $remarques,
        ));
        $full_name = "$ville - $nom - $adresse";
        return array(
            'message' => "Gymnase ajouté : $full_name",
            'report' => array('id' => $id, 'full_name' => $full_name),
        );
    }

    /**
     * Gymnase déjà connu qui correspond à celui qu'on veut créer, ou null.
     */
    public function find_existing_gymnasium(string $nom, string $adresse, string $code_postal, string $ville, ?string $gps): ?array
    {
        $coordinates = empty($gps) ? null : self::parse_gps($gps);
        $nom = self::normalize_name($nom);
        $adresse = self::normalize_address($adresse);
        $ville = self::normalize($ville);
        foreach ($this->getGymnasiums() as $gymnasium) {
            $same_town = self::normalize((string)$gymnasium['ville']) === $ville
                || (string)$gymnasium['code_postal'] === $code_postal;
            if ($same_town && $nom !== '' && self::normalize_name((string)$gymnasium['nom']) === $nom) {
                return $gymnasium;
            }
            if ($same_town && $adresse !== '' && self::normalize_address((string)$gymnasium['adresse']) === $adresse) {
                return $gymnasium;
            }
            $other = empty($gymnasium['gps']) ? null : self::parse_gps((string)$gymnasium['gps']);
            if ($coordinates !== null && $other !== null && self::distance_in_meters($coordinates, $other) < 30) {
                return $gymnasium;
            }
        }
        return null;
    }

    /** « 43.52, 5.44 » → [43.52, 5.44], null si ce ne sont pas des coordonnées. */
    public static function parse_gps(string $gps): ?array
    {
        if (!preg_match('/^\s*(-?\d{1,3}(?:\.\d+)?)\s*,\s*(-?\d{1,3}(?:\.\d+)?)\s*$/', $gps, $m)) {
            return null;
        }
        $lat = (float)$m[1];
        $lon = (float)$m[2];
        if (abs($lat) > 90 || abs($lon) > 180) {
            return null;
        }
        return array($lat, $lon);
    }

    public static function distance_in_meters(array $a, array $b): float
    {
        $rad = M_PI / 180;
        $dlat = ($b[0] - $a[0]) * $rad;
        $dlon = ($b[1] - $a[1]) * $rad;
        $h = sin($dlat / 2) ** 2 + cos($a[0] * $rad) * cos($b[0] * $rad) * sin($dlon / 2) ** 2;
        return 2 * 6371000 * asin(min(1, sqrt($h)));
    }

    /** Minuscules sans accents ni ponctuation : « Aix-en-Provence » → « aix en provence ». */
    public static function normalize(string $value): string
    {
        $value = mb_strtolower($value, 'UTF-8');
        $value = strtr($value, array(
            'à' => 'a', 'â' => 'a', 'ä' => 'a', 'á' => 'a', 'ç' => 'c', 'é' => 'e', 'è' => 'e', 'ê' => 'e',
            'ë' => 'e', 'î' => 'i', 'ï' => 'i', 'í' => 'i', 'ô' => 'o', 'ö' => 'o', 'ó' => 'o', 'ù' => 'u',
            'û' => 'u', 'ü' => 'u', 'ú' => 'u', 'ÿ' => 'y', 'œ' => 'oe', 'æ' => 'ae',
        ));
        $value = preg_replace('/[^a-z0-9]+/', ' ', $value);
        return trim(preg_replace('/\s+/', ' ', $value));
    }

    /** Nom sans les mots génériques : « Gymnase du Charrel » = « CHARREL ». */
    private static function normalize_name(string $nom): string
    {
        $words = array_diff(explode(' ', self::normalize($nom)),
            array('gymnase', 'salle', 'complexe', 'sportif', 'sportive', 'omnisports', 'multisports',
                'de', 'du', 'des', 'la', 'le', 'les', 'l', 'd'));
        return implode(' ', $words);
    }

    /** Adresse avec les abréviations de voie développées : « AV » = « Avenue ». */
    private static function normalize_address(string $adresse): string
    {
        $abbreviations = array('av' => 'avenue', 'ave' => 'avenue', 'bd' => 'boulevard', 'bld' => 'boulevard',
            'bvd' => 'boulevard', 'ch' => 'chemin', 'chem' => 'chemin', 'rte' => 'route', 'pl' => 'place',
            'imp' => 'impasse', 'all' => 'allee', 'crs' => 'cours', 'qu' => 'quai', 'sq' => 'square',
            'st' => 'saint', 'ste' => 'sainte');
        $words = array_map(fn($word) => $abbreviations[$word] ?? $word, explode(' ', self::normalize($adresse)));
        return implode(' ', $words);
    }

    /**
     * @throws Exception
     */
    public function saveGymnasium(
        $nom,
        $adresse,
        $code_postal,
        $ville,
        $gps,
        $nb_terrain,
        $id = null,
        $remarques = null
    )
    {
        $inputs = array(
            'nom' => $nom,
            'adresse' => $adresse,
            'code_postal' => $code_postal,
            'ville' => $ville,
            'gps' => $gps,
            'nb_terrain' => $nb_terrain,
            'remarques' => $remarques,
            'id' => $id,
        );
        $this->save($inputs);
    }

}