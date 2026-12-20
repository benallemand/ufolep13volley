/**
 * Carte d'un match, commune à trois écrans :
 * - validation des matchs (admin/matches.html), avec le bouton « Valider » ;
 * - « Mes matchs » et « Matchs du club » du responsable, avec les actions de
 *   report ;
 * - vue liste des phases finales, publique.
 *
 * Elle ne reçoit qu'une ligne de `matchs_view` (`match`) ; chaque écran ajoute
 * ses boutons dans l'emplacement `actions`. Ce qui ne s'applique pas est
 * masqué : division en phase finale, suivi avant la date du match ou pour un
 * forfait, email sans adresse connue.
 *
 * Suivi : cinq étapes (présents, fiches équipes, score, feuilles de match,
 * sondage), un point par équipe — vert fait, rouge manquant, gris pas encore
 * dû (l'étape précédente n'est pas faite).
 */
const on = v => Number(v) === 1;
const WEEKDAYS = ['dim.', 'lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.'];
const REPORTS = {
    ASKED_BY_DOM: {label: 'report demandé', css: 'badge-warning'},
    ASKED_BY_EXT: {label: 'report demandé', css: 'badge-warning'},
    ACCEPTED_BY_DOM: {label: 'report accepté', css: 'badge-success'},
    ACCEPTED_BY_EXT: {label: 'report accepté', css: 'badge-success'},
    REFUSED_BY_DOM: {label: 'report refusé', css: 'badge-error'},
    REFUSED_BY_EXT: {label: 'report refusé', css: 'badge-error'},
    REFUSED_BY_ADMIN: {label: 'report refusé', css: 'badge-error'},
};

export default {
    props: {
        match: {
            type: Object,
            required: true,
        }
    },
    template: `
      <div class="card-body p-4 gap-3" data-testid="match-card" :data-code-match="match.code_match">
        <div class="flex items-center gap-2 flex-wrap text-xs opacity-80">
          <span class="badge badge-ghost badge-sm whitespace-nowrap">
            {{ match.libelle_competition }}
            <template v-if="showDivision">
              ·&nbsp;<a :href="$url('/pages/home.html#/divisions/'+match.code_competition+'/'+match.division)"
                        target="_blank" class="link" title="Voir la division">D{{ match.division }}</a>
            </template>
          </span>
          <span v-if="dateLabel" class="whitespace-nowrap">{{ dateLabel }}</span>
          <span class="ms-auto flex items-center gap-3 text-sm">
            <a :href="matchUrl()" target="_blank" class="link link-info" title="Page du match"
               aria-label="Page du match"><i class="fas fa-up-right-from-square"></i></a>
            <a v-if="mailtoLink" :href="mailtoLink" target="_blank" class="link link-info"
               title="Écrire aux deux équipes" aria-label="Écrire aux deux équipes"><i class="fas fa-envelope"></i></a>
          </span>
        </div>

        <div>
          <div v-for="side in ['dom', 'ext']" :key="side"
               class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-2" :data-testid="'match-card-team-' + side">
            <span class="truncate" :class="teamClass(side)" :title="match['equipe_' + side]">{{ match['equipe_' + side] }}</span>
            <span v-if="isPlayed" class="text-xl font-semibold tabular-nums text-right min-w-5"
                  :class="{'opacity-60': winner && winner !== side}">{{ match['score_equipe_' + side] }}</span>
            <span v-else class="text-xs opacity-60">{{ side === 'dom' ? 'dom.' : 'ext.' }}</span>
          </div>
          <div v-if="sets.length" class="flex flex-wrap gap-1 mt-2" data-testid="match-card-sets">
            <span v-for="(set, i) in sets" :key="i" class="badge badge-ghost badge-sm tabular-nums">{{ set }}</span>
          </div>
          <div v-if="!isPlayed && match.gymnasium" class="text-xs opacity-70 mt-2">
            <i class="fas fa-location-dot mr-1" aria-hidden="true"></i>{{ match.gymnasium }}
          </div>
        </div>

        <ol v-if="showTracker" class="grid grid-cols-5 gap-1" data-testid="match-card-tracker" aria-label="Suivi du match">
          <li v-for="step in steps" :key="step.key" class="flex flex-col items-center gap-1 text-[11px] opacity-90 text-center"
              :data-step="step.key">
            <span class="flex gap-0.5">
              <span v-for="(dot, i) in step.dots" :key="i" class="inline-block w-2.5 h-2.5 rounded-full"
                    :class="dotClass(dot.state)" :data-state="dot.state" :title="dot.title" role="img"
                    :aria-label="dot.title"></span>
            </span>
            {{ step.label }}
          </li>
        </ol>

        <div v-if="badges.length" class="flex flex-wrap gap-1" data-testid="match-card-badges">
          <template v-for="badge in badges" :key="badge.label">
            <a v-if="badge.href" :href="badge.href" target="_blank" class="badge badge-sm" :class="badge.css">
              <i v-if="badge.icon" class="fas mr-1" :class="badge.icon" aria-hidden="true"></i>{{ badge.label }}
            </a>
            <span v-else class="badge badge-sm" :class="badge.css">
              <i v-if="badge.icon" class="fas mr-1" :class="badge.icon" aria-hidden="true"></i>{{ badge.label }}
            </span>
          </template>
        </div>

        <details v-if="hasNote" class="text-sm">
          <summary class="cursor-pointer text-xs opacity-70">Voir le commentaire</summary>
          <p class="mt-1 whitespace-pre-line break-words">{{ match.note }}</p>
        </details>

        <div class="flex flex-wrap items-center gap-2 border-t border-base-300 pt-3 mt-auto">
          <span class="text-xs opacity-50 font-mono">{{ match.code_match }}</span>
          <a v-if="isMatchToday && !isMatchFinished"
             :href="$url('/live.html?id_match=' + match.code_match + '&mode=scorer')"
             class="btn btn-primary btn-sm ms-auto" target="_blank">
            <i class="fas fa-edit mr-1"></i>Mode scoreur
          </a>
          <div class="w-full empty:hidden"><slot name="actions"></slot></div>
        </div>
      </div>
    `,
    computed: {
        matchDate() {
            const m = /^(\d{2})\/(\d{2})\/(\d{4})$/.exec(this.match.date_reception || '');
            return m ? new Date(Number(m[3]), Number(m[2]) - 1, Number(m[1])) : null;
        },
        dateLabel() {
            if (!this.matchDate) return this.match.date_reception || '';
            const time = /^(\d{1,2}):(\d{2})/.exec(this.match.heure_reception || '');
            return `${WEEKDAYS[this.matchDate.getDay()]} ${this.match.date_reception}`
                + (time ? ` · ${time[1].padStart(2, '0')}:${time[2]}` : '');
        },
        isMatchDatePassed() {
            if (!this.matchDate) return false;
            const today = new Date();
            today.setHours(0, 0, 0, 0);
            return this.matchDate <= today;
        },
        isMatchToday() {
            if (!this.match.date_reception) return false;
            return this.match.date_reception === new Date().toLocaleDateString('fr-FR');
        },
        isMatchFinished() {
            return Number(this.match.score_equipe_dom) === 3 || Number(this.match.score_equipe_ext) === 3;
        },
        isPlayed() {
            return Number(this.match.score_equipe_dom) > 0 || Number(this.match.score_equipe_ext) > 0;
        },
        winner() {
            if (Number(this.match.score_equipe_dom) === 3) return 'dom';
            if (Number(this.match.score_equipe_ext) === 3) return 'ext';
            return null;
        },
        sets() {
            const sets = [];
            for (let s = 1; s <= 5; s++) {
                const dom = Number(this.match[`set_${s}_dom`]) || 0;
                const ext = Number(this.match[`set_${s}_ext`]) || 0;
                if (dom > 0 || ext > 0) sets.push(`${dom}-${ext}`);
            }
            return sets;
        },
        showDivision() {
            return !!this.match.division && !['kf', 'cf'].includes(this.match.code_competition);
        },
        isForfeit() {
            return on(this.match.is_forfait);
        },
        // pas de suivi avant le match, ni pour un forfait (aucune fiche attendue)
        showTracker() {
            return this.isMatchDatePassed && !this.isForfeit;
        },
        steps() {
            const m = this.match;
            const name = side => m[`equipe_${side}`];
            const playersFilled = on(m.is_match_player_filled);
            const playersOk = playersFilled && !m.count_status;
            const teamOk = {dom: on(m.is_sign_team_dom), ext: on(m.is_sign_team_ext)};
            const scoreOk = on(m.is_match_score_filled) || this.isMatchFinished;
            const sheetOk = {dom: on(m.is_sign_match_dom), ext: on(m.is_sign_match_ext)};
            const surveyOk = {dom: on(m.is_survey_filled_dom), ext: on(m.is_survey_filled_ext)};
            const frozen = teamOk.dom || teamOk.ext;
            const closed = sheetOk.dom && sheetOk.ext;
            // fait / manquant / pas encore dû (l'étape précédente n'est pas faite)
            const state = (done, due) => done ? 'done' : (due ? 'missing' : 'pending');
            const bySide = (ok, due, what) => ['dom', 'ext'].map(side => ({
                state: state(ok[side], due),
                title: `${name(side)} : ${what} ${ok[side] ? 'oui' : 'non'}`,
            }));
            return [
                {key: 'presents', label: 'Présents', dots: [{
                    state: state(playersOk, true),
                    title: playersOk ? 'Présents renseignés' : (m.count_status || 'Présents non renseignés'),
                }]},
                {key: 'fiches', label: 'Fiches', dots: bySide(teamOk, playersFilled, 'fiche équipes signée')},
                {key: 'score', label: 'Score', dots: [{
                    state: state(scoreOk, frozen),
                    title: scoreOk ? 'Score saisi' : 'Score non saisi',
                }]},
                {key: 'feuilles', label: 'Feuilles', dots: bySide(sheetOk, scoreOk, 'feuille de match signée')},
                {key: 'sondage', label: 'Sondage', dots: bySide(surveyOk, closed, 'sondage rempli')},
            ];
        },
        badges() {
            const m = this.match;
            const badges = [];
            if (on(m.certif)) badges.push({label: 'Certifié', css: 'badge-success', icon: 'fa-check'});
            if (this.isForfeit) badges.push({label: 'forfait', css: 'badge-error'});
            if (on(m.has_forbidden_player)) {
                badges.push({label: 'pb licence(s)', css: 'badge-error', icon: 'fa-triangle-exclamation',
                    href: this.matchUrl('presents')});
            }
            // présents insuffisants (pas assez de joueurs, mixité…) : dit quoi
            if (this.showTracker && m.count_status) {
                badges.push({label: m.count_status, css: 'badge-error', href: this.matchUrl('presents')});
            }
            const report = REPORTS[m.report_status];
            if (report) badges.push({label: report.label, css: report.css});
            return badges;
        },
        mailtoLink() {
            const emails = [this.match.email_dom, this.match.email_ext, this.match.contact_com].filter(email => email);
            if (!emails.length) return null;
            const divisionPart = this.match.division ? ` D${this.match.division}` : '';
            const subject = `${this.match.libelle_competition}${divisionPart} - ${this.match.code_match} - ${this.match.equipe_dom} vs ${this.match.equipe_ext}`;
            const body = "Bonjour,\n\n[Votre message ici]\n\nCordialement";
            return `mailto:${emails.join(',')}?subject=${encodeURIComponent(subject)}&body=${encodeURIComponent(body)}`;
        },
        hasNote() {
            return !['null', '', null, undefined].includes(this.match.note);
        },
    },
    methods: {
        matchUrl(step = '') {
            return this.$url('/match.html?id_match=' + this.match.id_match + (step ? '#' + step : ''));
        },
        teamClass(side) {
            if (!this.winner) return '';
            return this.winner === side ? 'font-semibold' : 'opacity-60';
        },
        dotClass(state) {
            return {done: 'bg-success', missing: 'bg-error', pending: 'bg-base-300'}[state];
        },
    },
};
