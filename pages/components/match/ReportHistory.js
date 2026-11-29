import {reportStatusLabel} from "../../../utils/reportUtils.js";

/**
 * Cycle de vie de la demande de report d'un match (#498), sur la page du
 * match : où en est la demande, date initiale et actuelle, puis chaque étape
 * (qui, quand, motif, date transmise), de la plus ancienne à la plus récente.
 *
 * `history` vient de `matchmgr/get_report_history` ; le compte qui a agi
 * (`login`) n'y est renseigné que pour la commission.
 */
const EVENTS = {
    ask: {icon: 'fa-calendar-plus', color: 'text-info', title: team => `Report demandé par ${team}`},
    accept: {icon: 'fa-circle-check', color: 'text-success', title: team => `Report accepté par ${team}`},
    refuse: {icon: 'fa-circle-xmark', color: 'text-error', title: team => `Report refusé par ${team}`},
    refuse_admin: {icon: 'fa-gavel', color: 'text-error', title: () => 'Report refusé par la commission'},
    date: {icon: 'fa-calendar-check', color: 'text-success', title: team => `Nouvelle date transmise par ${team}`},
};

export default {
    props: {
        matchData: {type: Object, required: true},
        history: {type: Object, required: true},
    },
    computed: {
        statusLabel() {
            return reportStatusLabel(this.matchData, this.history);
        },
        dateMoved() {
            return !!this.history.date_original && this.history.date_original !== this.history.date_reception;
        },
        hasUntracedRequest() {
            return this.history.report_status !== 'NOT_ASKED' && this.history.events.length === 0;
        },
    },
    methods: {
        def(event) {
            return EVENTS[event.event];
        },
        // le journal écrit « équipe(compétition) » : on reprend le nom affiché
        // sur la page quand l'équipe est l'une des deux du match
        title(event) {
            const team = event.side ? this.matchData[`equipe_${event.side}`] : event.actor;
            return this.def(event).title(team || event.actor);
        },
    },
    template: `
      <div data-testid="report-history">
        <p class="text-sm font-medium" data-testid="report-status">{{ statusLabel }}</p>
        <p v-if="dateMoved" class="text-sm mt-1" data-testid="report-dates">
          Date initiale : <strong>{{ history.date_original }}</strong>
          — date actuelle : <strong>{{ history.date_reception }}</strong>
        </p>

        <ol v-if="history.events.length" class="mt-3 ms-2 border-s-2 border-base-300 space-y-3">
          <li v-for="(event, i) in history.events" :key="i" class="relative ps-5" :data-event="event.event">
            <span class="absolute -start-[0.6rem] top-0.5 bg-base-100 leading-none" aria-hidden="true">
              <i class="fas" :class="[def(event).icon, def(event).color]"></i>
            </span>
            <div class="text-sm font-semibold break-words">{{ title(event) }}</div>
            <div class="text-xs opacity-70">
              {{ event.date }}
              <template v-if="event.login">
                · compte {{ event.login }}<template v-if="event.acting_admin"> (via {{ event.acting_admin }})</template>
              </template>
            </div>
            <blockquote v-if="event.reason" class="text-sm mt-1 border-s-2 border-base-300 ps-2 italic break-words whitespace-pre-line">{{ event.reason }}</blockquote>
            <div v-if="event.report_date" class="text-sm mt-1">
              Nouvelle date : <strong>{{ event.report_date }}</strong>
              <span v-if="event.previous_date" class="opacity-70"> (au lieu du {{ event.previous_date }})</span>
            </div>
          </li>
        </ol>
        <p v-else-if="hasUntracedRequest" class="text-sm mt-2 opacity-70">
          Les étapes de cette demande n'ont pas laissé de trace datée dans l'historique.
        </p>
      </div>
    `,
};
