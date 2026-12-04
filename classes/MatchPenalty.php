<?php
require_once __DIR__ . '/Generic.php';
require_once __DIR__ . '/Emails.php';
require_once __DIR__ . '/Sanction.php';

/**
 * Manquements relevés automatiquement (issues #345, #475).
 *
 * Feuille de match non signée des deux côtés 7 jours après l'horaire du match
 * (article 8 du règlement général, issue #456) : une sanction « constatée »
 * est enregistrée pour **chacune des deux équipes**, même si l'une a signé
 * (décision de la commission), avec 1 point en moins comme base de décision.
 * Championnats seulement.
 *
 * Issue #531 : la sanction envisagée n'est plus annoncée aux équipes. Les deux
 * responsables apprennent que le match pourra être sanctionné en fin de saison,
 * et pourquoi : qui avait signé la feuille, qui ne l'avait pas fait. Ce détail
 * est gardé dans le commentaire de la sanction, pour la commission.
 *
 * Depuis #475, rien n'est retiré du classement : la commission applique ou
 * lève la sanction en réunion de fin de demi-saison (écran « Sanctions »,
 * classe `Sanction`). Un manquement n'est relevé qu'une fois par match et par
 * équipe, même levé ensuite, et reste si la feuille est signée plus tard.
 */
class MatchPenalty extends Generic
{
    /** Motif de la sanction relevée (catalogue `Sanction::MOTIFS`). */
    const MOTIF_UNSIGNED_SHEET = 'feuille_non_signee';
    /** Délai de signature des deux équipes, en jours (article 8 du règlement général). */
    const UNSIGNED_SHEET_DELAY_DAYS = 7;
    /** Mise en service : pas de manquement relevé pour les matchs d'avant. */
    const UNSIGNED_SHEET_SINCE = '2026-10-01';
    /** Base de décision pour la commission : 1 point en moins (jamais annoncée aux équipes). */
    const UNSIGNED_SHEET_POINTS = 1;
    /** Compétitions concernées : les championnats (même liste que `sql/unsigned_match_sheets.sql`). */
    const CHAMPIONSHIPS = array('m', 'f', 'mo');

    /**
     * Date limite de signature de la feuille de match, au format « lundi
     * 16/11/2026 à 20:30 » : horaire du match (fin de journée sans créneau
     * connu) + 7 jours, comme le relevé du cron. Null hors championnat ou
     * sans date de match (issue #486).
     * @param array $match ligne de `matchs_view`
     */
    public static function unsigned_sheet_deadline(array $match): ?string
    {
        if (!in_array($match['code_competition'] ?? '', self::CHAMPIONSHIPS, true)
            || empty($match['date_reception'])) {
            return null;
        }
        $time = empty($match['heure_reception']) ? '23:59' : $match['heure_reception'];
        $start = DateTime::createFromFormat('d/m/Y H:i', $match['date_reception'] . ' ' . $time);
        if ($start === false) {
            return null;
        }
        $deadline = $start->modify('+' . self::UNSIGNED_SHEET_DELAY_DAYS . ' days');
        $days = array('dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi');
        return $days[(int)$deadline->format('w')] . ' ' . $deadline->format('d/m/Y') . ' à ' . $deadline->format('H:i');
    }

    private Sanction $sanction;

    public function __construct()
    {
        parent::__construct();
        $this->table_name = 'sanctions';
        $this->sanction = new Sanction();
    }

    /**
     * Relève les manquements dus. Appelé par le cron horaire.
     * @param string|null $since date de mise en service (aaaa-mm-jj), pour les tests
     * @return int nombre de sanctions constatées (une par équipe)
     * @throws Exception
     */
    public function apply_unsigned_sheet_penalties(?string $since = null): int
    {
        $matches = $this->sql_manager->execute(
            file_get_contents(__DIR__ . '/../sql/unsigned_match_sheets.sql'),
            array(
                array('type' => 's', 'value' => $since ?? self::UNSIGNED_SHEET_SINCE),
                array('type' => 'i', 'value' => self::UNSIGNED_SHEET_DELAY_DAYS),
                array('type' => 's', 'value' => self::MOTIF_UNSIGNED_SHEET),
            ));
        $recorded = 0;
        foreach ($matches as $match) {
            $new = false;
            $detail = self::signatures_detail($match);
            foreach (array('dom', 'ext') as $side) {
                if ($this->sanction->record_automatic((int)$match['id_match'], (int)$match["id_equipe_$side"],
                    $match['code_competition'], self::MOTIF_UNSIGNED_SHEET, 'points', self::UNSIGNED_SHEET_POINTS,
                    $detail)) {
                    // une ligne par équipe, rangée dans son historique (#425)
                    $this->addActivity("Match " . $match['code_match'] . " pouvant être sanctionné en fin de saison "
                        . "(feuille de match non signée à " . self::UNSIGNED_SHEET_DELAY_DAYS . " jours) : "
                        . $detail, $match["id_equipe_$side"]);
                    $new = true;
                    $recorded++;
                }
            }
            if ($new) {
                $this->notify($match, $detail);
            }
        }
        return $recorded;
    }

    /**
     * Qui avait signé la feuille de match au moment du relevé (issue #531) :
     * c'est la raison donnée aux deux responsables, et l'élément qui permet à
     * la commission de ne sanctionner que l'équipe en faute.
     */
    public static function signatures_detail(array $match): string
    {
        $dom = (int)($match['is_sign_match_dom'] ?? 0) === 1;
        $ext = (int)($match['is_sign_match_ext'] ?? 0) === 1;
        $prefix = self::UNSIGNED_SHEET_DELAY_DAYS . " jours après le match, la feuille de match ";
        if ($dom && !$ext) {
            return $prefix . "était signée par {$match['equipe_dom']}, mais pas par {$match['equipe_ext']}.";
        }
        if ($ext && !$dom) {
            return $prefix . "était signée par {$match['equipe_ext']}, mais pas par {$match['equipe_dom']}.";
        }
        return $prefix . "n'était signée par aucune des deux équipes.";
    }

    /**
     * Prévient les deux équipes, par la file d'emails.
     * @throws Exception
     */
    private function notify(array $match, string $detail): void
    {
        $destinations = array_filter(array($match['email_dom'] ?? '', $match['email_ext'] ?? ''));
        if (empty($destinations)) {
            return;
        }
        (new Emails())->insert_generic_email(
            __DIR__ . '/../templates/emails/penalty_unsigned_match_sheet.fr.html',
            array(
                'code_match' => htmlspecialchars($match['code_match'], ENT_QUOTES),
                'equipe_dom' => htmlspecialchars($match['equipe_dom'], ENT_QUOTES),
                'equipe_ext' => htmlspecialchars($match['equipe_ext'], ENT_QUOTES),
                'date_reception' => htmlspecialchars($match['date_reception'], ENT_QUOTES),
                'signatures' => htmlspecialchars($detail, ENT_QUOTES),
            ),
            implode(';', $destinations));
    }
}
