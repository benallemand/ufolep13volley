<?php
require_once __DIR__ . '/../vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;

require_once __DIR__ . '/../classes/Configuration.php';
require_once __DIR__ . '/../classes/MatchMgr.php';
require_once __DIR__ . '/../classes/Generic.php';

require_once __DIR__ . '/../vendor/phpmailer/phpmailer/src/Exception.php';
require_once __DIR__ . '/../vendor/phpmailer/phpmailer/src/PHPMailer.php';
require_once __DIR__ . '/../vendor/phpmailer/phpmailer/src/SMTP.php';

class Emails extends Generic
{
    /**
     * Echappement des donnees inserees dans un gabarit d'email (issue #292).
     *
     * Les gabarits de `templates/emails/` sont du HTML, et les valeurs qu'on y
     * substitue viennent de la base : noms d'equipe et de joueur, saisis par
     * des responsables sans aucun filtrage a l'entree. Sans echappement, un nom
     * d'equipe valant `<img src=x onerror=...>` se retrouvait tel quel dans
     * `emails.body`, puis execute chez le destinataire qui ouvrait le message.
     *
     * A appliquer meme maintenant que le journal des messages rend le corps
     * dans une iframe cloisonnee : ces corps partent aussi par email, vers des
     * clients de messagerie dont on ne maitrise pas le rendu.
     */
    private static function escapeHtml(?string $value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Meme chose, pour une valeur dont le HTML est VOULU.
     *
     * `players_view.teams_list` est un `GROUP_CONCAT(... SEPARATOR '<br/>')` :
     * les sauts de ligne font partie du format. Les echapper afficherait
     * « &lt;br/&gt; » dans le mail. On echappe donc chaque element de la liste
     * et on laisse les separateurs intacts.
     */
    private static function escapeHtmlList(?string $value): string
    {
        $parts = explode('<br/>', (string)$value);
        return implode('<br/>', array_map([self::class, 'escapeHtml'], $parts));
    }

    private MatchMgr $match;
    private Team $team;

    private Configuration $configuration;

    /**
     * Emails constructor.
     */
    public function __construct()
    {
        parent::__construct();
        $this->table_name = 'emails';
        $this->match = new MatchMgr();
        $this->team = new Team();
        $this->configuration = new Configuration();
    }

    /**
     * @param $subject
     * @param string $body
     * @param string $to
     * @param string $cc
     * @param string $bcc
     * @param string|null $reply_to adresse de réponse ; NULL = contact@ (issue #526)
     * @return int|string
     * @throws Exception
     */
    public function insert_email($subject,
                                 string $body,
                                 string $to,
                                 string $cc = "",
                                 string $bcc = "",
                                 ?string $reply_to = null): int|string
    {
        $sql = "INSERT INTO emails (
                    from_email,
                    to_email,
                    cc,
                    bcc,
                    subject,
                    body,
                    reply_to) VALUES (?,
                                  ?,
                                  ?,
                                  ?,
                                  ?,
                                  ?,
                                  ?)";
        $bindings = array();
        $bindings[] = array(
            'type' => 's',
            'value' => $this->configuration->mail_username
        );
        $bindings[] = array(
            'type' => 's',
            'value' => $to
        );
        $bindings[] = array(
            'type' => 's',
            'value' => $cc
        );
        $bindings[] = array(
            'type' => 's',
            'value' => $bcc
        );
        $bindings[] = array(
            'type' => 's',
            'value' => $subject
        );
        $bindings[] = array(
            'type' => 's',
            'value' => $body
        );
        $bindings[] = array(
            'type' => 's',
            'value' => $reply_to
        );
        return $this->sql_manager->execute($sql, $bindings);
    }

    /**
     * @param $subject
     * @param $body
     * @param $to
     * @param null $cc
     * @param null $bcc
     * @throws Exception
     */
    public function sendEmail($subject, $body, $to, $cc = null, $bcc = null, ?string $reply_to = null): void
    {
        if (empty($to)) {
            error_log("Email does not have any TO, subject: $subject, body: $body");
            return;
        }
        $mail = new PHPMailer();
        $this->configuration->mail_function === 'mail' ? $mail->isMail() : $mail->isSMTP();
        $mail->CharSet = "UTF-8";
        $mail->Host = $this->configuration->mail_host;
        $mail->SMTPAuth = $this->configuration->mail_smtpauth;
        $mail->Username = $this->configuration->mail_username;
        // force email recipients to me, as this is not prod server
        if ($mail->Username === 'benallemand@gmail.com') {
            $to = "benallemand@gmail.com";
            $cc = "benallemand@gmail.com";
            $bcc = "benallemand@gmail.com";
        }
        $mail->Password = $this->configuration->mail_password;
        $mail->SMTPSecure = $this->configuration->mail_smtpsecure;
        $mail->Port = $this->configuration->mail_port;
        $mail->setFrom($this->configuration->mail_username, 'UFOLEP 13 Volleyball');
        foreach (explode(';', $to) as $toAddress) {
            $mail->addAddress($toAddress);
        }
        if (!empty($cc)) {
            foreach (explode(';', $cc) as $ccAddress) {
                $mail->addCC($ccAddress);
            }
        }
        if (!empty($bcc)) {
            foreach (explode(';', $bcc) as $bccAddress) {
                $mail->addBCC($bccAddress);
            }
        }
        // Formulaire de contact (#526) : la commission répond au visiteur.
        // Partout ailleurs, les réponses vont à contact@.
        if (!empty($reply_to)) {
            $mail->addReplyTo($reply_to);
        } else {
            $mail->addReplyTo('contact@ufolep13volley.org', 'UFOLEP 13 Volleyball');
        }
        $mail->WordWrap = 50;
        $mail->Subject = $subject;
        $mail->Body = $mail->msgHTML($body);
        if ($mail->Username === 'benallemand@gmail.com') {
            return;
        }
        if (!$mail->send()) {
            throw new Exception("Erreur dans l'envoi de mail : " . $mail->ErrorInfo);
        }
    }


    /**
     * @param $email
     * @param $login
     * @param $password
     * @param bool $send_now false pour les creations de comptes en lot
     *                       (`Register::set_up_season`, `create_teams_and_accounts`),
     *                       ou N envois synchrones depasseraient
     *                       `max_execution_time` sur le mutualise OVH : ces
     *                       emails-la restent au cron horaire.
     * @throws Exception
     */
    public function sendMailNewUser($email, $login, $password, bool $send_now = true): void
    {
        $message = file_get_contents(__DIR__ . '/../templates/emails/sendMailNewUser.fr.html');
        $message = str_replace('%login%', self::escapeHtml($login), $message);
        $message = str_replace('%password%', self::escapeHtml($password ?: ''), $message);
        $email_id = $this->insert_email(
            "[UFOLEP13VOLLEY]Identifiants de connexion",
            $message,
            $email);
        if ($send_now) {
            // identifiants de connexion : le destinataire attend devant son ecran
            $this->send_email_now($email_id);
        }
    }

    /**
     * @throws Exception
     */
    public function send_reset_password($email, $login, $url): void
    {
        $user_teams = $this->team->get_user_team_by_user($login);
        $team_names = array();
        foreach ($user_teams as $user_team) {
            $team_names[] = $this->team->getTeamName($user_team['team_id']);
        }

        $message = file_get_contents('../templates/emails/send_reset_password.fr.html');
        $message = str_replace('%login%', self::escapeHtml($login), $message);
        $message = str_replace('%team_name%', self::escapeHtml(implode(',', $team_names)), $message);
        $message = str_replace('%url%', self::escapeHtml($url), $message);

        $this->send_email_now($this->insert_email(
            "[UFOLEP13VOLLEY]Réinitialisation de mot de passe",
            $message,
            $email));
    }

    /**
     * @param $code_match
     * @param $reason
     * @param $id_team
     * @throws Exception
     */
    public function sendMailAskForReport($code_match, $reason, $id_team): void
    {
        $teamName = $this->team->getTeamName($id_team);
        $teams_emails = $this->match->getTeamsEmailsFromMatchReport($code_match);
        $to = implode(';', $teams_emails);

        $message = file_get_contents('../templates/emails/sendMailAskForReport.fr.html');
        $message = str_replace('%code_match%', self::escapeHtml($code_match), $message);
        $message = str_replace('%reason%', self::escapeHtml($reason), $message);
        $message = str_replace('%team_name%', self::escapeHtml($teamName), $message);

        $this->send_email_now($this->insert_email(
            "[UFOLEP13VOLLEY]Demande de report de $teamName pour le match $code_match",
            $message,
            $to));
    }

    /**
     * @param $code_match
     * @param $report_date
     * @param $id_team
     * @throws Exception
     */
    public function sendMailGiveReportDate($code_match, $report_date, $id_team): void
    {
        $teamName = $this->team->getTeamName($id_team);
        $teams_emails = $this->match->getTeamsEmailsFromMatchReport($code_match);
        $to = implode(';', $teams_emails);

        $message = file_get_contents('../templates/emails/sendMailGiveReportDate.fr.html');
        $message = str_replace('%code_match%', self::escapeHtml($code_match), $message);
        $message = str_replace('%report_date%', self::escapeHtml($report_date), $message);
        $message = str_replace('%team_name%', self::escapeHtml($teamName), $message);

        $this->send_email_now($this->insert_email(
            "[UFOLEP13VOLLEY]Transmission de date de report de $teamName pour le match $code_match",
            $message,
            $to));
    }

    /**
     * @param $code_match
     * @param $reason
     * @param $id_team
     * @throws Exception
     */
    public function sendMailRefuseReport($code_match, $reason, $id_team): void
    {
        $teamName = $this->team->getTeamName($id_team);
        $teams_emails = $this->match->getTeamsEmailsFromMatchReport($code_match);
        $to = implode(';', $teams_emails);

        $message = file_get_contents('../templates/emails/sendMailRefuseReport.fr.html');
        $message = str_replace('%code_match%', self::escapeHtml($code_match), $message);
        $message = str_replace('%reason%', self::escapeHtml($reason), $message);
        $message = str_replace('%team_name%', self::escapeHtml($teamName), $message);

        $this->send_email_now($this->insert_email(
            "[UFOLEP13VOLLEY]Refus de report de $teamName pour le match $code_match",
            $message,
            $to));
    }

    /**
     * @param $code_match
     * @param $id_team
     * @throws Exception
     */
    public function sendMailAcceptReport($code_match, $id_team): void
    {
        $teamName = $this->team->getTeamName($id_team);
        $teams_emails = $this->match->getTeamsEmailsFromMatchReport($code_match);
        $to = implode(';', $teams_emails);

        $message = file_get_contents('../templates/emails/sendMailAcceptReport.fr.html');
        $message = str_replace('%code_match%', self::escapeHtml($code_match), $message);
        $message = str_replace('%team_name%', self::escapeHtml($teamName), $message);

        $this->send_email_now($this->insert_email(
            "[UFOLEP13VOLLEY]Report accepté par $teamName pour le match $code_match",
            $message,
            $to));
    }

    /**
     * @param $code_match
     * @param $reason
     * @throws Exception
     */
    public function sendMailRefuseReportAdmin($code_match, $reason): void
    {
        $teams_emails = $this->match->getTeamsEmailsFromMatchReport($code_match);
        $to = implode(';', $teams_emails);

        $message = file_get_contents('../templates/emails/sendMailRefuseReportAdmin.fr.html');
        $message = str_replace('%code_match%', self::escapeHtml($code_match), $message);
        $message = str_replace('%reason%', self::escapeHtml($reason), $message);

        $this->send_email_now($this->insert_email(
            "[UFOLEP13VOLLEY]Refus de report par la commission pour le match $code_match",
            $message,
            $to));
    }

    /**
     * @param $code_match
     * @throws Exception
     * @throws Exception
     */
    public function team_sheet_to_be_signed($code_match): void
    {
        $match = $this->match->get_match_by_code_match($code_match);
        if ($match['is_sign_team_dom'] == 1) {
            $to = $match['email_ext'];
            $cc = $match['email_dom'];
            $team_name = $match['equipe_dom'];
        } elseif ($match['is_sign_team_ext'] == 1) {
            $to = $match['email_dom'];
            $cc = $match['email_ext'];
            $team_name = $match['equipe_ext'];
        } else {
            throw new Exception("Les fiches équipes n'ont pas été signées !");
        }
        $url_match = self::match_url($match['id_match'], 'presents');
        // insert for sending
        $this->send_email_now($this->insert_generic_email(
            __DIR__ . '/../templates/emails/team_sheet_to_be_signed.fr.html',
            array(
                'code_match' => $code_match,
                'team_name' => $team_name,
                'url_match' => $url_match,
            ),
            $to,
            $cc
        ));
    }

    /**
     * @param $code_match
     * @throws Exception
     * @throws Exception
     */
    public function match_sheet_to_be_signed($code_match): void
    {
        $match = $this->match->get_match_by_code_match($code_match);
        if ($match['is_sign_match_dom'] == 1) {
            $to = $match['email_ext'];
            $cc = $match['email_dom'];
            $team_name = $match['equipe_dom'];
        } elseif ($match['is_sign_match_ext'] == 1) {
            $to = $match['email_dom'];
            $cc = $match['email_ext'];
            $team_name = $match['equipe_ext'];
        } else {
            throw new Exception("Les feuilles de match n'ont pas été signées !");
        }
        $url_match = self::match_url($match['id_match'], 'feuille');
        // insert for sending
        $this->send_email_now($this->insert_generic_email(
            __DIR__ . '/../templates/emails/match_sheet_to_be_signed.fr.html',
            array(
                'code_match' => $code_match,
                'team_name' => $team_name,
                'url_match' => $url_match,
                'deadline_notice' => $this->match_sheet_deadline_notice($match),
            ),
            $to,
            $cc
        ));
    }

    /**
     * @param $code_match
     * @throws Exception
     * @throws Exception
     */
    public function team_sheet_signed($code_match): void
    {
        $match = $this->match->get_match_by_code_match($code_match);
        if ($match['is_sign_team_dom'] == 1 && $match['is_sign_team_ext'] == 1) {
            $to = implode(';', array($match['email_ext'], $match['email_dom']));
        } else {
            throw new Exception("Les fiches équipes n'ont pas été signées par les 2 équipes !");
        }
        $url_match = self::match_url($match['id_match'], 'score');
        // insert for sending
        $this->send_email_now($this->insert_generic_email(
            __DIR__ . '/../templates/emails/team_sheet_signed.fr.html',
            array(
                'code_match' => $code_match,
                'url_match' => $url_match,
                'deadline_notice' => $this->match_sheet_deadline_notice($match),
            ),
            $to
        ));
    }

    /**
     * Lien vers la page de match unique, ouverte sur l'étape voulue (#490) :
     * presents, score, feuille ou sondage.
     */
    public static function match_url($id_match, string $step = ''): string
    {
        return 'https://www.ufolep13volley.org/match.html?id_match=' . (int)$id_match . ($step === '' ? '' : '#' . $step);
    }

    /**
     * Prévient de l'annulation d'une signature (#490) : l'autre équipe, avec
     * en copie celle qui annule ; les deux si la commission annule.
     * @param array $match le match après l'annulation (ligne de matchs_view)
     * @param string $kind 'team' (fiche équipes) ou 'match' (feuille de match)
     * @param string[] $sides côtés dont la signature est annulée
     * @throws Exception
     */
    public function signature_cancelled(array $match, string $kind, array $sides, bool $by_commission): void
    {
        $what = $kind === 'team' ? 'la fiche équipes (les présents)' : 'la feuille de match (le score)';
        if ($by_commission) {
            $by = 'la commission';
            $to = implode(';', array_filter(array($match['email_dom'] ?? '', $match['email_ext'] ?? '')));
            $cc = '';
        } else {
            $side = $sides[0];
            $other = $side === 'dom' ? 'ext' : 'dom';
            $by = $match["equipe_$side"];
            $to = (string)($match["email_$other"] ?? '');
            $cc = (string)($match["email_$side"] ?? '');
        }
        if ($kind === 'team') {
            $still = array();
            foreach (array('dom', 'ext') as $s) {
                if ((int)$match["is_sign_team_$s"] === 1) {
                    $still[] = $match["equipe_$s"];
                }
            }
            $consequence = empty($still)
                ? "Plus aucune signature n'est en place : les présents sont de nouveau modifiables par les deux "
                . "équipes. Une fois corrigés, chaque équipe signe de nouveau la fiche équipes."
                : "Les présents restent figés tant que la signature de " . implode(' et ', $still)
                . " est en place. Si une correction est nécessaire, cette signature doit aussi être annulée "
                . "sur la page du match ; les présents seront alors modifiables, puis à signer de nouveau.";
        } else {
            $consequence = "Le score est de nouveau modifiable. La feuille de match devra être signée de nouveau "
                . "une fois le score vérifié.";
        }
        if ($to === '' && $cc === '') {
            return;
        }
        // envoyé tout de suite, comme les emails de signature
        $this->send_email_now($this->insert_generic_email(
            __DIR__ . '/../templates/emails/signature_cancelled.fr.html',
            array(
                'code_match' => htmlspecialchars($match['code_match'], ENT_QUOTES),
                'equipe_dom' => htmlspecialchars($match['equipe_dom'], ENT_QUOTES),
                'equipe_ext' => htmlspecialchars($match['equipe_ext'], ENT_QUOTES),
                'by' => htmlspecialchars($by, ENT_QUOTES),
                'what' => $what,
                'consequence' => htmlspecialchars($consequence, ENT_QUOTES),
                'url_match' => self::match_url($match['id_match'], $kind === 'team' ? 'presents' : 'feuille'),
            ),
            $to === '' ? $cc : $to,
            $to === '' ? '' : $cc
        ));
    }

    /**
     * Prévient une équipe que l'adversaire (ou la commission) a modifié ses
     * présents (#492) : la liste est commune aux deux équipes. En copie,
     * l'équipe qui a fait la modification.
     * @param array $match ligne de matchs_view
     * @param string $side côté de l'équipe dont les présents ont changé
     * @param string $actor nom de l'équipe qui a modifié, ou « la commission »
     * @param string[] $added joueurs ajoutés
     * @param string[] $removed joueurs retirés
     * @param string|null $actor_side côté de l'équipe qui a modifié ; null pour la commission
     * @throws Exception
     */
    public function players_changed_by_other(array $match, string $side, string $actor, array $added, array $removed,
                                             ?string $actor_side): void
    {
        $to = (string)($match["email_$side"] ?? '');
        $cc = $actor_side === null ? '' : (string)($match["email_$actor_side"] ?? '');
        if ($to === '') {
            return;
        }
        $list = static fn(array $names): string => empty($names) ? 'aucun'
            : htmlspecialchars(implode(', ', $names), ENT_QUOTES);
        $this->send_email_now($this->insert_generic_email(
            __DIR__ . '/../templates/emails/players_changed_by_other.fr.html',
            array(
                'code_match' => htmlspecialchars($match['code_match'], ENT_QUOTES),
                'team_name' => htmlspecialchars($match["equipe_$side"], ENT_QUOTES),
                'actor' => htmlspecialchars($actor, ENT_QUOTES),
                'added' => $list($added),
                'removed' => $list($removed),
                'url_match' => self::match_url($match['id_match'], 'presents'),
            ),
            $to,
            $cc
        ));
    }

    /**
     * Rappel de la date limite de signature de la feuille de match, en
     * championnat ; chaîne vide sinon (issue #486).
     */
    private function match_sheet_deadline_notice(array $match): string
    {
        require_once __DIR__ . '/MatchPenalty.php';
        $deadline = MatchPenalty::unsigned_sheet_deadline($match);
        if ($deadline === null) {
            return '';
        }
        return '<strong>Date limite : ' . htmlspecialchars($deadline, ENT_QUOTES) . '</strong>. '
            . 'Chaque équipe doit avoir signé la feuille de match ' . MatchPenalty::UNSIGNED_SHEET_DELAY_DAYS
            . ' jours après le match (article 8 du règlement général) ; au-delà, le match pourra être '
            . 'sanctionné, sur décision de la commission en fin de saison.<br><br>';
    }

    /**
     * @param $code_match
     * @throws Exception
     * @throws Exception
     */
    public function match_sheet_signed($code_match): void
    {
        $match = $this->match->get_match_by_code_match($code_match);
        if ($match['is_sign_match_dom'] == 1) {
            $to = implode(';', array($match['email_ext'], $match['email_dom']));
        } else {
            throw new Exception("Les feuilles de match n'ont pas été signées par les 2 équipes !");
        }
        $url_survey = self::match_url($match['id_match'], 'sondage');
        // insert for sending
        $this->send_email_now($this->insert_generic_email(
            __DIR__ . '/../templates/emails/match_sheet_signed.fr.html',
            array(
                'code_match' => $code_match,
                'url_survey' => $url_survey,
            ),
            $to
        ));
    }

    /**
     * @param int $id
     * @throws Exception
     */
    public function delete_email(int $id): void
    {
        $sql = "DELETE FROM emails WHERE id = ?";
        $bindings = array();
        $bindings[] = array(
            'type' => 'i',
            'value' => $id
        );
        $this->sql_manager->execute($sql, $bindings);
    }

    /**
     * @throws Exception
     */
    public function delete_emails($where = "1=1"): void
    {
        $sql = "DELETE FROM emails 
                WHERE $where";
        $bindings = array();
        $this->sql_manager->execute($sql, $bindings);
    }

    /**
     * @param int $player_id
     * @return int|string
     * @throws Exception
     */
    public function insert_email_notify_activated_player(int $player_id): int|string
    {
        require_once __DIR__ . "/Players.php";
        $players_manager = new Players();
        $player = $players_manager->get_player($player_id);
        $player_related_emails = $players_manager->get_related_emails($player_id);
        if (count($player_related_emails) === 0) {
            return 0;
        }
        $message = file_get_contents(__DIR__ . '/../templates/emails/notify_activated_player.fr.html');
        $message = str_replace('%full_name%', self::escapeHtml($player['full_name']), $message);
        $message = str_replace('%date_homologation%', self::escapeHtml($player['date_homologation']), $message);
        $message = str_replace('%teams_list%', self::escapeHtmlList($player['teams_list'] === null ? '' : $player['teams_list']), $message);
        return $this->insert_email(
            "[UFOLEP13VOLLEY]La licence de " . $player['full_name'] . " a été validée par la commission",
            $message,
            implode(';', $player_related_emails),
            "contact@ufolep13volley.org");
    }

    /**
     * @param string $where
     * @return array
     * @throws Exception
     */
    public function get_emails(string $where = "1=1"): array
    {
        $sql = "SELECT * FROM emails WHERE $where";
        return $this->sql_manager->execute($sql);
    }

    /**
     * @param $id
     * @param string $status
     * @throws Exception
     */
    public function set_email_status($id, string $status): void
    {
        $sql = "UPDATE emails SET sending_status = ? WHERE id = ?";
        $bindings = array();
        $bindings[] = array(
            'type' => 's',
            'value' => $status
        );
        $bindings[] = array(
            'type' => 'i',
            'value' => $id
        );
        $this->sql_manager->execute($sql, $bindings);
    }

    /**
     * @param $id
     * @throws Exception
     */
    public function set_sent_date($id): void
    {
        $sql = "UPDATE emails SET sent_date = NOW() WHERE id = ?";
        $bindings = array();
        $bindings[] = array(
            'type' => 'i',
            'value' => $id
        );
        $this->sql_manager->execute($sql, $bindings);
    }

    /**
     * @param int $register_id
     * @return int|string
     * @throws Exception|Exception
     */
    public function insert_email_notify_registration(int $register_id): int|string
    {
        require_once __DIR__ . "/Register.php";
        $manager = new Register();
        $register = $manager->get_register($register_id);
        $message = file_get_contents(__DIR__ . '/../templates/emails/notify_registration.fr.html');
        $params = array(
            'new_team_name',
            'club',
            'competition',
            'old_team',
            'leader_name',
            'leader_first_name',
            'leader_email',
            'leader_phone',
            'court_1',
            'day_court_1',
            'hour_court_1',
            'court_2',
            'day_court_2',
            'hour_court_2',
            'remarks',
        );
        foreach ($params as $param) {
            if (empty($register[$param])) {
                $register[$param] = '';
            }
            $message = str_replace("%$param%", $register[$param], $message);
        }
        $email_id = $this->insert_email(
            "[UFOLEP13VOLLEY]L'inscription de l'équipe " . $register['new_team_name'] . " a bien été prise en compte",
            $message,
            implode(';', array($register['leader_email'])),
            "contact@ufolep13volley.org");
        // accuse de reception d'inscription : le responsable vient de valider le
        // formulaire, il attend la confirmation tout de suite (issue #305)
        $this->send_email_now($email_id);
        return $email_id;
    }

    /**
     * Envoie tout de suite un email qu'on vient de mettre en file (issue #305).
     *
     * Les emails partent normalement au passage du cron horaire
     * (`cron/hourly.php`). C'est le bon fonctionnement pour les envois groupes,
     * pas pour ceux qui repondent a une action que l'utilisateur vient de faire :
     * identifiants de connexion, prise en compte d'une inscription, workflow de
     * report de match, modification de date. Le destinataire est devant son
     * ecran, il ne va pas attendre une heure.
     *
     * Ne PAS utiliser `send_pending_emails()` pour ca : cette methode vide toute
     * la file (jusqu'a 50 mails, dont les groupes qu'on voulait laisser au cron)
     * de facon synchrone dans la requete HTTP, et ecrit sur la sortie standard en
     * cas d'echec, ce qui pollue le JSON des reponses AJAX.
     *
     * L'echec d'envoi ne remonte jamais a l'appelant : une creation de compte ne
     * doit pas echouer parce que le SMTP est indisponible. La ligne reste alors
     * en `ERROR` et l'admin la rejoue avec « Relancer les emails en erreur »
     * (`retry_error_emails`).
     *
     * @param int|string $email_id identifiant rendu par `insert_email()`
     */
    public function send_email_now(int|string $email_id): void
    {
        $email_id = (int)$email_id;
        if ($email_id <= 0) {
            return;
        }
        try {
            $emails = $this->get_emails("id = $email_id AND sending_status = 'TO_DO'");
            if (count($emails) === 0) {
                return;
            }
            $email = $emails[0];
            $this->sendEmail(
                $email['subject'],
                $email['body'],
                $email['to_email'],
                $email['cc'],
                $email['bcc'],
                $email['reply_to'] ?? null
            );
            $this->set_email_status($email_id, 'DONE');
            $this->set_sent_date($email_id);
        } catch (Exception $exception) {
            error_log("Envoi immediat de l'email $email_id en echec : " . $exception->getMessage());
            try {
                $this->set_email_status($email_id, 'ERROR');
            } catch (Exception $ignored) {
                error_log("Impossible de marquer l'email $email_id en erreur : " . $ignored->getMessage());
            }
        }
    }

    public const CONTACT_ADDRESS = 'contact@ufolep13volley.org';
    /** Envois du formulaire de contact tolérés par heure, par adresse puis en tout. */
    public const CONTACT_MAX_PER_SENDER_PER_HOUR = 3;
    public const CONTACT_MAX_PER_HOUR = 30;
    /** En deçà, le formulaire a été rempli par un robot. */
    public const CONTACT_MIN_SECONDS = 3;

    /**
     * Formulaire de contact du site (issue #526).
     *
     * Écrit directement à contact@ depuis La Poste, Yahoo, Outlook… (DMARC
     * p=reject), un message pouvait finir en spam dès qu'un relais le
     * modifiait. Ici, c'est le site qui l'envoie, depuis sa propre adresse :
     * les contrôles SPF/DMARC portent sur notre domaine, quel que soit le
     * fournisseur du visiteur, dont l'adresse va en Reply-To.
     *
     * Anti-robots, sans CAPTCHA :
     *  - `website` est un champ invisible : rempli, c'est un robot. On répond
     *    comme si de rien n'était, sans rien envoyer ;
     *  - `duration` (secondes passées sur le formulaire, mesurées par la page) :
     *    trop court, c'est un robot ;
     *  - plafonds d'envois par heure, par adresse et en tout.
     *
     * @throws Exception 400 sur une saisie invalide, 429 au-delà des plafonds
     */
    public function send_contact_message(string $name,
                                         string $email,
                                         string $subject,
                                         string $message,
                                         string $website = '',
                                         string $duration = '0'): void
    {
        if (trim($website) !== '') {
            return;
        }
        if ((int)$duration < self::CONTACT_MIN_SECONDS) {
            throw new Exception("Message envoyé trop vite : merci de réessayer dans quelques secondes.", 400);
        }
        // pas de saut de ligne dans ce qui part en en-tête (objet, nom)
        $name = trim(preg_replace('/\s+/u', ' ', $name));
        $subject = trim(preg_replace('/\s+/u', ' ', $subject));
        $email = trim($email);
        $message = trim(str_replace("\r\n", "\n", $message));
        if ($name === '' || mb_strlen($name) > 100) {
            throw new Exception("Indiquez votre nom (100 caractères au plus).", 400);
        }
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || mb_strlen($email) > 254) {
            throw new Exception("L'adresse email n'est pas valide : c'est à elle que la commission répondra.", 400);
        }
        if ($subject === '' || mb_strlen($subject) > 150) {
            throw new Exception("Indiquez l'objet de votre message (150 caractères au plus).", 400);
        }
        if (mb_strlen($message) < 10 || mb_strlen($message) > 5000) {
            throw new Exception("Votre message doit faire entre 10 et 5000 caractères.", 400);
        }
        $recent = $this->sql_manager->execute(
            "SELECT COUNT(*) AS total, COALESCE(SUM(reply_to = ?), 0) AS from_sender
             FROM emails
             WHERE subject LIKE '[contact]%' AND creation_date > NOW() - INTERVAL 1 HOUR",
            array(array('type' => 's', 'value' => $email)));
        if ((int)$recent[0]['from_sender'] >= self::CONTACT_MAX_PER_SENDER_PER_HOUR
            || (int)$recent[0]['total'] >= self::CONTACT_MAX_PER_HOUR) {
            throw new Exception("Trop de messages envoyés depuis une heure : merci de réessayer plus tard.", 429);
        }

        $body = file_get_contents(__DIR__ . '/../templates/emails/contact_message.fr.html');
        $body = str_replace('%name%', self::escapeHtml($name), $body);
        $body = str_replace('%email%', self::escapeHtml($email), $body);
        $body = str_replace('%subject%', self::escapeHtml($subject), $body);
        $body = str_replace('%context%', $this->contact_context(), $body);
        $body = str_replace('%message%', nl2br(self::escapeHtml($message)), $body);
        $email_id = $this->insert_email(
            "[contact] $subject",
            $body,
            self::CONTACT_ADDRESS,
            "",
            "",
            $email);
        // le visiteur attend devant son écran ; un échec repart au cron horaire
        $this->send_email_now($email_id);
    }

    /**
     * Qui écrit, quand la personne est connectée : de quoi répondre sans
     * avoir à lui redemander son équipe.
     */
    private function contact_context(): string
    {
        if (!UserManager::is_connected()) {
            return "<strong>Connecté :</strong> non<br>";
        }
        $lines = array("<strong>Compte :</strong> " . self::escapeHtml($_SESSION['login'] ?? ''));
        if (!empty($_SESSION['id_equipe'])) {
            try {
                $team = $this->team->getTeamName($_SESSION['id_equipe']);
                $lines[] = "<strong>Équipe :</strong> " . self::escapeHtml((string)$team);
            } catch (Exception) {
                // le nom d'équipe n'est qu'un confort
            }
        }
        if (UserManager::isAdmin()) {
            $lines[] = "<strong>Rôle :</strong> administrateur";
        }
        return implode('<br>', $lines) . '<br>';
    }

    /**
     * @throws Exception|Exception
     */
    public function send_pending_emails(): void
    {
        $pending_emails = $this->get_emails("sending_status = 'TO_DO' AND creation_date > CURDATE() - INTERVAL 10 DAY LIMIT 50");
        foreach ($pending_emails as $pending_email) {
            try {
                $this->sendEmail(
                    $pending_email['subject'],
                    $pending_email['body'],
                    $pending_email['to_email'],
                    $pending_email['cc'],
                    $pending_email['bcc'],
                    $pending_email['reply_to'] ?? null
                );
            } catch (Exception $exception) {
                print_r("ERROR");
                $this->set_email_status($pending_email['id'], 'ERROR');
                print_r($exception->getMessage());
                continue;
            }
            $this->set_email_status($pending_email['id'], 'DONE');
            $this->set_sent_date($pending_email['id']);
        }
    }

    /**
     * Renvoie un email précis (issue #314), là où `retry_error_emails()`
     * relance tous les ERROR d'un coup. Typiquement un email d'action
     * utilisateur (identifiants, accusé d'inscription…) parti en erreur, ou
     * qu'un destinataire dit ne pas avoir reçu. La ligne repasse en TO_DO puis
     * part aussitôt par `send_email_now()` : un échec ne lève rien, il se lit
     * dans le statut (`get_email_status`).
     * @throws Exception
     */
    public function resend_email($id): void
    {
        if (!UserManager::isAdmin()) {
            throw new Exception("Seuls les administrateurs peuvent renvoyer un email !", 403);
        }
        $id = Generic::parse_id($id, "identifiant d'email");
        $emails = $this->get_emails("id = $id");
        if (empty($emails)) {
            throw new Exception("Email introuvable !", 404);
        }
        $this->set_email_status($id, 'TO_DO');
        $this->send_email_now($id);
        $this->addActivity("Email renvoyé à " . $emails[0]['to_email'] . " : " . $emails[0]['subject']);
    }

    /**
     * Statut d'envoi d'un email, sans son corps : l'écran relit une ligne
     * après un renvoi sans recharger les messages (issue #314).
     * @throws Exception
     */
    public function get_email_status($id): array
    {
        $id = Generic::parse_id($id, "identifiant d'email");
        $rows = $this->sql_manager->execute(
            "SELECT id, sending_status, DATE_FORMAT(sent_date, '%d/%m/%Y %H:%i:%s') AS sent_date
             FROM emails WHERE id = ?",
            array(array('type' => 'i', 'value' => $id)));
        if (empty($rows)) {
            throw new Exception("Email introuvable !", 404);
        }
        return $rows[0];
    }

    /**
     * @throws Exception|Exception
     */
    public function retry_error_emails(): void
    {
        $sql = file_get_contents(__DIR__ . '/../sql/retry_error_emails.sql');
        $this->sql_manager->execute($sql);
    }

    /**
     * @param $message
     * @return string
     * @throws Exception
     */
    private function getH1FromHtmlString($message): string
    {
        $doc = new DomDocument;
        $doc->validateOnParse = true;
        if (!$doc->loadHTML($message)) {
            throw new Exception("Erreur de lecture du modèle HTML !");
        }
        $h1NodeList = $doc->getElementsByTagName('h1');
        if ($h1NodeList->length === 0) {
            throw new Exception("Pas d'en-tête dans le modèle HTML !");
        }
        return $h1NodeList->item(0)->textContent;
    }

    /**
     * @param $template_file_path
     * @param $array_data_to_replace
     * @param $destination_email
     * @param string $cc
     * @param string $bcc
     * @return int|string identifiant de la ligne inseree, pour `send_email_now()`
     * @throws Exception
     */
    public function insert_generic_email($template_file_path, $array_data_to_replace, $destination_email, ?string $cc = "", ?string $bcc = ""): int|string
    {
        // Une équipe sans adresse de responsable donne NULL : sans cela, la
        // signature d'une fiche plantait au lieu de mettre l'email en file
        // (issue #419).
        $destination_email = (string)$destination_email;
        $cc = (string)$cc;
        $bcc = (string)$bcc;
        $message = file_get_contents($template_file_path);
        foreach ($array_data_to_replace as $data_to_replace_key => $data_to_replace_value) {
            $message = str_replace(
                "%$data_to_replace_key%",
                empty($data_to_replace_value) ? '' : $data_to_replace_value,
                $message);
        }
        $subject = "[UFOLEP13VOLLEY] " . $this->getH1FromHtmlString($message);
        $serverName = filter_input(INPUT_SERVER, 'SERVER_NAME');
        switch ($serverName) {
            case 'localhost':
                return $this->insert_email(
                    $subject,
                    $message,
                    implode(";", array("benallemand@gmail.com")),
                    $cc,
                    $bcc
                );
            default:
                return $this->insert_email(
                    $subject,
                    $message,
                    $destination_email,
                    $cc,
                    $bcc);
        }
    }

    /**
     * @throws Exception
     */
    public function insert_email_activity(): void
    {
        $activities = $this->sql_manager->sql_get_last_day_activity();
        if (count($activities) == 0) {
            return;
        }
        $string_activities = "";
        foreach ($activities as $activity) {
            $string_activities .= "<tr>
            <td>" . $activity['date'] . "</td>
            <td>" . $activity['nom_equipe'] . "</td>
            <td>" . $activity['competition'] . "</td>
            <td>" . $activity['description'] . "</td>
            <td>" . $activity['utilisateur'] . "</td>
            <td>" . $activity['email_utilisateur'] . "</td>
        </tr>";
        }
        $this->insert_generic_email(
            __DIR__ . '/../templates/emails/sendMailActivity.fr.html',
            array(
                'activity' => $string_activities
            ),
            implode(";", array(
                "contact@ufolep13volley.org"
            ))
        );
    }

    /**
     * @throws Exception
     */
    public function insert_email_matches_not_reported(): void
    {
        $matches_not_reported = $this->sql_manager->sql_get_matches_not_reported();
        if (count($matches_not_reported) == 0) {
            return;
        }
        foreach ($matches_not_reported as $match_not_reported) {
            $email = implode(";", array(
                $match_not_reported['responsable_reception'],
                $match_not_reported['responsable_visiteur']
            ));
            if (empty($email)) {
                continue;
            }
            $this->insert_generic_email(
                __DIR__ . '/../templates/emails/sendMailMatchNotReported.fr.html',
                array(
                    'equipe_reception' => $match_not_reported['equipe_reception'],
                    'equipe_visiteur' => $match_not_reported['equipe_visiteur'],
                    'date_reception' => $match_not_reported['date_reception']
                ),
                $email
            );
        }
    }

    /**
     * @throws Exception
     */
    public function insert_email_next_matches(): void
    {
        $teams = $this->sql_manager->sql_get_ids_team_requesting_next_matches();
        if (count($teams) == 0) {
            return;
        }
        foreach ($teams as $team) {
            $next_matches = $this->sql_manager->sql_get_next_matches_for_team($team['team_id']);
            if (count($next_matches) == 0) {
                continue;
            }
            $html_next_matches = "";
            foreach ($next_matches as $next_match) {
                $html_next_matches .= "<tr>";
                $html_next_matches .= "<td>";
                $html_next_matches .= $next_match['equipe_domicile'];
                $html_next_matches .= "</td>";
                $html_next_matches .= "<td>";
                $html_next_matches .= $next_match['equipe_exterieur'];
                $html_next_matches .= "</td>";
                $html_next_matches .= "<td>";
                $html_next_matches .= $next_match['code_match'];
                $html_next_matches .= "</td>";
                $html_next_matches .= "<td>";
                $html_next_matches .= $next_match['date'];
                $html_next_matches .= "</td>";
                $html_next_matches .= "<td>";
                $html_next_matches .= $next_match['heure'];
                $html_next_matches .= "</td>";
                $html_next_matches .= "<td>";
                $html_next_matches .= $next_match['responsable'];
                $html_next_matches .= "</td>";
                $html_next_matches .= "<td>";
                $html_next_matches .= $next_match['telephone'];
                $html_next_matches .= "</td>";
                $html_next_matches .= "<td>";
                $html_next_matches .= $next_match['email'];
                $html_next_matches .= "</td>";
                $html_next_matches .= "<td>";
                $html_next_matches .= $next_match['creneaux'];
                $html_next_matches .= "</td>";
                $html_next_matches .= "</tr>";
            }
            $team_emails = $this->sql_manager->sql_get_email_from_team_id($team['team_id']);
            if (count($team_emails) == 0) {
                continue;
            }
            $email = $team_emails[0]['email'];
            if (empty($email)) {
                continue;
            }
            $this->insert_generic_email(
                __DIR__ . '/../templates/emails/sendMailNextMatches.fr.html',
                array(
                    'next_matches' => $html_next_matches
                ),
                $email
            );
        }
    }

    /**
     * @throws Exception
     */
    public function insert_email_players_without_licence_number(): void
    {
        $players_without_licence_number = $this->sql_manager->sql_get_players_without_licence_number();
        if (count($players_without_licence_number) == 0) {
            return;
        }
        foreach ($players_without_licence_number as $players_without_licence_number_per_leader) {
            $email = $players_without_licence_number_per_leader['responsable'];
            if (empty($email)) {
                continue;
            }
            $this->insert_generic_email(
                __DIR__ . '/../templates/emails/sendMailPlayersWithoutLicenceNumber.fr.html',
                array(
                    'joueurs' => $players_without_licence_number_per_leader['joueurs'],
                    'club' => $players_without_licence_number_per_leader['club'],
                    'equipe' => $players_without_licence_number_per_leader['equipe'],
                    'responsable' => $players_without_licence_number_per_leader['responsable']
                ),
                $email
            );
        }
    }

    /** Rappels des signatures manquantes : jours après le match (issue #538). */
    const MISSING_SIGNATURES_REMINDER_DAYS = array(3, 6);

    /**
     * Matchs passés, non certifiés, à qui il manque une signature ou un
     * sondage, avec leur date limite et les rappels déjà envoyés.
     * @throws Exception
     */
    private function get_matches_missing_signatures(): array
    {
        require_once __DIR__ . '/MatchPenalty.php';
        return $this->sql_manager->execute(file_get_contents(__DIR__ . '/../sql/match_missing_sheets.sql'),
            array(array('type' => 'i', 'value' => MatchPenalty::UNSIGNED_SHEET_DELAY_DAYS)));
    }

    /**
     * Adresses des responsables des équipes à qui il manque quelque chose.
     * Forfait : seule la feuille de match est exigée.
     */
    private static function missing_signatures_recipients(array $data): string
    {
        $target_mails = array();
        foreach (array('dom', 'ext') as $side) {
            $missing = $data["is_sign_match_$side"] != 'ok'
                || (!$data['is_forfeit']
                    && ($data["is_sign_team_$side"] != 'ok' || $data["is_survey_filled_$side"] != 'ok'));
            if ($missing && !empty($data["email_$side"])) {
                $target_mails[] = $data["email_$side"];
            }
        }
        return implode(';', $target_mails);
    }

    private static function missing_signatures_data(array $data): array
    {
        return array(
            'code_match' => $data['code_match'],
            'equipe_dom' => $data['equipe_dom'],
            'equipe_ext' => $data['equipe_ext'],
            'date_reception' => $data['date_reception'],
            'is_sign_team_dom' => $data['is_sign_team_dom'],
            'is_sign_match_dom' => $data['is_sign_match_dom'],
            'is_survey_filled_dom' => $data['is_survey_filled_dom'],
            'is_sign_team_ext' => $data['is_sign_team_ext'],
            'is_sign_match_ext' => $data['is_sign_match_ext'],
            'is_survey_filled_ext' => $data['is_survey_filled_ext'],
        );
    }

    /**
     * Rappel du lundi : matchs dont la date limite est passée et qui sont
     * encore incomplets. Avant la date limite, les rappels de J+3 et J+6 s'en
     * chargent (issue #538).
     * @throws Exception
     */
    public function insert_mail_match_not_fully_signed(): void
    {
        foreach ($this->get_matches_missing_signatures() as $data) {
            if (!$data['is_deadline_passed']) {
                continue;
            }
            $email = self::missing_signatures_recipients($data);
            if (empty($email)) {
                continue;
            }
            $this->insert_generic_email(
                __DIR__ . '/../templates/emails/send_mail_match_not_fully_signed.fr.html',
                self::missing_signatures_data($data),
                $email
            );
        }
    }

    /**
     * Rappels des signatures manquantes à J+3 puis J+6 (dernier rappel), avant
     * la date limite, aux seules équipes à qui il manque quelque chose (issue
     * #538). Chaque rappel est noté dans `match_reminders` : jamais deux fois
     * le même, et un rappel manqué part le lendemain tant que la date limite
     * n'est pas passée (au-delà de J+6, seul le dernier rappel part).
     * @return int nombre de rappels mis en file
     * @throws Exception
     */
    public function insert_mail_missing_signatures_reminders(): int
    {
        [$first, $last] = self::MISSING_SIGNATURES_REMINDER_DAYS;
        $count = 0;
        foreach ($this->get_matches_missing_signatures() as $data) {
            $days = (int)$data['days_since_match'];
            if ($data['is_deadline_passed'] || $days < $first) {
                continue;
            }
            $step = $days >= $last ? $last : $first;
            if ($data["is_reminded_$step"]) {
                continue;
            }
            $email = self::missing_signatures_recipients($data);
            if (!empty($email)) {
                $this->insert_generic_email(
                    __DIR__ . '/../templates/emails/match_missing_signatures_reminder.fr.html',
                    array_merge(self::missing_signatures_data($data), array(
                        'reminder' => $step === $last ? 'dernier rappel' : 'rappel',
                        'deadline_notice' => $this->match_sheet_deadline_notice($data),
                    )),
                    $email
                );
                $count++;
            }
            // noté même sans destinataire : pas de nouvelle tentative chaque jour
            $this->sql_manager->execute("INSERT IGNORE INTO match_reminders SET id_match = ?, step = ?",
                array(array('type' => 'i', 'value' => (int)$data['id_match']), array('type' => 'i', 'value' => $step)));
        }
        return $count;
    }

    /**
     * @throws Exception
     */
    public function insert_email_team_leaders_without_email(): void
    {
        $team_leaders_without_email = $this->sql_manager->sql_get_team_leaders_without_email();
        if (count($team_leaders_without_email) == 0) {
            return;
        }
        $string_team_leaders_without_email = "";
        foreach ($team_leaders_without_email as $team_leader_without_email) {
            $string_team_leaders_without_email .= "<tr>
            <td>" . $team_leader_without_email['prenom'] . "</td>
            <td>" . $team_leader_without_email['nom'] . "</td>
            <td>" . $team_leader_without_email['competition'] . "</td>
            <td>" . $team_leader_without_email['equipe'] . "</td>
        </tr>";
        }
        $this->insert_generic_email(
            __DIR__ . '/../templates/emails/sendMailTeamLeadersWithoutEmail.fr.html',
            array(
                'team_leaders_without_email' => $string_team_leaders_without_email
            ),
            'contact@ufolep13volley.org'
        );
    }

    /**
     * @throws Exception
     */
    public function insert_email_team_recap(): void
    {
        $team_recaps = $this->sql_manager->sql_get_team_recaps();
        if (count($team_recaps) == 0) {
            return;
        }
        foreach ($team_recaps as $team_recap) {
            $email = $team_recap['club_email'];
            if (empty($email)) {
                continue;
            }
            $this->insert_generic_email(
                __DIR__ . '/../templates/emails/sendMailTeamRecap.fr.html',
                array(
                    'team_name' => $team_recap['team_name'],
                    'team_leader' => $team_recap['team_leader'],
                    'championship_name' => $team_recap['championship_name'],
                    'division' => $team_recap['division'],
                    'creneaux' => $team_recap['creneaux'],
                ),
                $email
            );
        }
    }

    /**
     * @throws Exception
     */
    public function insert_email_alert_report(): void
    {
        $pending_reports = $this->sql_manager->sql_get_pending_reports();
        if (count($pending_reports) == 0) {
            return;
        }
        foreach ($pending_reports as $pending_report) {
            $email = implode(";", array(
                $pending_report['email_home'],
                $pending_report['email_guest']
            ));
            if (empty($email)) {
                continue;
            }
            $this->insert_generic_email(
                __DIR__ . '/../templates/emails/sendMailAlertReport.fr.html',
                array(
                    'match_reference' => $pending_report['match_reference'],
                    'team_home' => $pending_report['team_home'],
                    'team_guest' => $pending_report['team_guest'],
                    'original_match_date' => $pending_report['original_match_date']
                ),
                $email
            );
        }
    }

    /**
     * @throws Exception
     */
    public function insert_email_missing_licences(): void
    {
        $teams_with_missing_licences = $this->sql_manager->get_teams_with_missing_licences();
        if (count($teams_with_missing_licences) == 0) {
            return;
        }
        foreach ($teams_with_missing_licences as $teams_with_missing_licence) {
            $email = implode(';', array($teams_with_missing_licence['responsable'], $teams_with_missing_licence['email']));
            if (empty($email)) {
                continue;
            }
            $this->insert_generic_email(
                __DIR__ . '/../templates/emails/sendMailTeamWithMissingLicences.fr.html',
                array(
                    'joueurs' => $teams_with_missing_licence['joueurs'],
                    'club' => $teams_with_missing_licence['club'],
                    'responsable' => $teams_with_missing_licence['responsable'],
                    'equipe' => $teams_with_missing_licence['equipe'],
                    'email' => $teams_with_missing_licence['email'],
                ),
                $email
            );
        }
    }

    /**
     * @return mixed
     * @throws Exception
     */
    public function get_last(): mixed
    {
        $emails = $this->get_emails("id IN (SELECT MAX(id) FROM emails)");
        return $emails[0];
    }

    public function getSql($query = "1=1"): string
    {
        return "SELECT 
                    id,
                    from_email,
                    to_email,
                    cc,
                    bcc,
                    subject,
                    body,
                    DATE_FORMAT(creation_date, '%d/%m/%Y %H:%i:%s') AS creation_date,
                    DATE_FORMAT(sent_date, '%d/%m/%Y %H:%i:%s') AS sent_date,
                    sending_status,
                    is_read
                FROM emails
                WHERE $query
                ORDER BY id DESC";
    }

    /**
     * Retourne les emails destinés à une équipe (to, cc, bcc matchent une adresse liée à l'équipe).
     * Accessible uniquement à l'admin ou au responsable de l'équipe en session.
     * @param int $id_equipe
     * @return array
     * @throws Exception
     */
    public function get_team_emails(int $id_equipe): array
    {
        if (!UserManager::isAdmin() && !UserManager::isTeamLeader()) {
            throw new Exception("Accès non autorisé !", 401);
        }
        if (UserManager::isTeamLeader()) {
            $session_team = (int)$_SESSION['id_equipe'];
            if ($session_team !== $id_equipe) {
                throw new Exception("Vous n'êtes pas autorisé à consulter les messages de cette équipe !", 401);
            }
        }
        $sql = "SELECT DISTINCT j.email
                FROM joueurs j
                JOIN joueur_equipe je ON je.id_joueur = j.id
                WHERE je.id_equipe = ?
                  AND j.email IS NOT NULL
                  AND j.email != ''";
        $bindings = array(
            array('type' => 'i', 'value' => $id_equipe),
        );
        $rows = $this->sql_manager->execute($sql, $bindings);
        if (empty($rows)) {
            return array();
        }
        $addresses = array_map(fn($r) => $r['email'], $rows);
        $placeholders = implode(',', array_fill(0, count($addresses), '?'));
        $addr_bindings = array_map(fn($a) => array('type' => 's', 'value' => $a), $addresses);
        $addr_bindings_2 = $addr_bindings;
        $addr_bindings_3 = $addr_bindings;
        $email_sql = "SELECT
                    id,
                    to_email,
                    cc,
                    bcc,
                    subject,
                    LEFT(body, 200) AS body_preview,
                    body,
                    DATE_FORMAT(creation_date, '%d/%m/%Y %H:%i:%s') AS creation_date_fmt,
                    DATE_FORMAT(sent_date, '%d/%m/%Y %H:%i:%s') AS sent_date_fmt,
                    sending_status,
                    is_read
                FROM emails
                WHERE (to_email IN ($placeholders)
                    OR cc IN ($placeholders)
                    OR bcc IN ($placeholders))
                ORDER BY creation_date DESC, id DESC";
        return $this->sql_manager->execute($email_sql, array_merge($addr_bindings, $addr_bindings_2, $addr_bindings_3));
    }

    /**
     * Met à jour le statut de lecture d'un email.
     * Accessible uniquement à l'admin ou au responsable d'une équipe qui a reçu cet email.
     * @param int $id
     * @param int $is_read
     * @throws Exception
     */
    public function set_read_status(int $id, int $is_read): void
    {
        if (!UserManager::isAdmin() && !UserManager::isTeamLeader()) {
            throw new Exception("Accès non autorisé !", 401);
        }
        if (UserManager::isTeamLeader()) {
            $id_equipe = (int)$_SESSION['id_equipe'];
            $emails = $this->get_team_emails($id_equipe);
            $ids = array_column($emails, 'id');
            if (!in_array($id, $ids)) {
                throw new Exception("Vous n'êtes pas autorisé à modifier cet email !", 401);
            }
        }
        $sql = "UPDATE emails SET is_read = ? WHERE id = ?";
        $bindings = array(
            array('type' => 'i', 'value' => $is_read ? 1 : 0),
            array('type' => 'i', 'value' => $id),
        );
        $this->sql_manager->execute($sql, $bindings);
    }

    /**
     * Marque tous les emails d'une équipe comme lus.
     * @param int $id_equipe
     * @throws Exception
     */
    public function mark_all_read(int $id_equipe): void
    {
        if (!UserManager::isAdmin() && !UserManager::isTeamLeader()) {
            throw new Exception("Accès non autorisé !", 401);
        }
        if (UserManager::isTeamLeader()) {
            $session_team = (int)$_SESSION['id_equipe'];
            if ($session_team !== $id_equipe) {
                throw new Exception("Vous n'êtes pas autorisé à modifier les messages de cette équipe !", 401);
            }
        }
        $emails = $this->get_team_emails($id_equipe);
        if (empty($emails)) {
            return;
        }
        $ids = array_column($emails, 'id');
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $bindings = array_map(fn($id) => array('type' => 'i', 'value' => $id), $ids);
        $this->sql_manager->execute(
            "UPDATE emails SET is_read = 1 WHERE id IN ($placeholders)",
            $bindings
        );
    }
}