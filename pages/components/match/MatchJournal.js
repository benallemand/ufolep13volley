/**
 * Journal du match (#555), réservé à la commission : chaque action
 * enregistrée sur le match (présents, signatures, score, report, date), du
 * plus ancien au plus récent, groupée par jour, avec l'heure, l'équipe et le
 * compte qui a agi (et l'admin qui agissait « en tant que »).
 *
 * `journal` vient de `matchmgr/get_match_journal`. Les signatures d'avant leur
 * journalisation (18/11/2026) sont reprises des emails envoyés
 * (`source: 'email'`) : l'heure est celle de l'email, le compte n'est pas connu.
 */
const TYPES = {
    players: {label: 'Présents', icon: 'fa-users', color: 'text-info'},
    signature: {label: 'Signatures', icon: 'fa-signature', color: 'text-success'},
    score: {label: 'Score', icon: 'fa-table-list', color: 'text-warning'},
    report: {label: 'Report', icon: 'fa-calendar-plus', color: 'text-secondary'},
    date: {label: 'Date', icon: 'fa-calendar-check', color: 'text-secondary'},
    sanction: {label: 'Sanction', icon: 'fa-gavel', color: 'text-error'},
    other: {label: 'Autre', icon: 'fa-circle-info', color: 'opacity-70'},
};

const DAY_FORMAT = new Intl.DateTimeFormat('fr-FR', {weekday: 'long', day: 'numeric', month: 'long', year: 'numeric'});

export default {
    props: {
        journal: {type: Object, required: true},
    },
    data() {
        return {filter: 'all', expanded: {}};
    },
    computed: {
        // seuls les filtres qui ont au moins une action
        filters() {
            const present = new Set(this.journal.events.map(e => e.type));
            return Object.keys(TYPES).filter(type => present.has(type));
        },
        days() {
            const days = [];
            this.journal.events
                .filter(e => this.filter === 'all' || e.type === this.filter)
                .forEach(event => {
                    let day = days[days.length - 1];
                    if (!day || day.key !== event.day) {
                        day = {key: event.day, label: this.dayLabel(event.day), events: []};
                        days.push(day);
                    }
                    day.events.push(event);
                });
            return days;
        },
    },
    methods: {
        type(event) {
            return TYPES[event.type] || TYPES.other;
        },
        dayLabel(day) {
            const label = DAY_FORMAT.format(new Date(`${day}T12:00:00`));
            return label.charAt(0).toUpperCase() + label.slice(1);
        },
        // le code du match, répété dans chaque action, n'apporte rien ici
        text(event) {
            const code = this.journal.code_match;
            return event.comment
                .replace(` — match ${code}`, '')
                .replace(` pour le match ${code}`, '')
                .replace(`Match ${code} `, 'Match ')
                .replace(`Le match ${code} `, 'Le match ')
                // avant #555, la modification n'était pas détaillée
                .replace(/a ete modifie$/, 'a été modifié (détail non enregistré à l\'époque)');
        },
        isLong(event) {
            return this.text(event).length > 140;
        },
        toggle(event) {
            this.expanded = {...this.expanded, [event.id]: !this.expanded[event.id]};
        },
    },
    template: `
      <div data-testid="match-journal">
        <div v-if="filters.length > 1" class="flex flex-wrap gap-1 mb-3" role="group" aria-label="Filtrer le journal">
          <button type="button" class="btn btn-xs" :class="filter === 'all' ? 'btn-primary' : 'btn-ghost border-base-300'"
                  @click="filter = 'all'" data-testid="journal-filter-all">Tout</button>
          <button v-for="key in filters" :key="key" type="button" class="btn btn-xs"
                  :class="filter === key ? 'btn-primary' : 'btn-ghost border-base-300'"
                  @click="filter = key" :data-testid="'journal-filter-' + key">{{ type({type: key}).label }}</button>
        </div>

        <p v-if="!journal.events.length" class="text-sm opacity-70">Aucune action enregistrée sur ce match.</p>

        <div v-for="day in days" :key="day.key" class="mb-2">
          <div class="text-xs opacity-70 mb-1">{{ day.label }}</div>
          <ol class="divide-y divide-base-300 border-t border-base-300">
            <li v-for="event in day.events" :key="event.id" class="grid grid-cols-[4.5rem_1.5rem_minmax(0,1fr)] gap-2 py-2"
                :data-type="event.type" data-testid="journal-event">
              <span class="text-sm opacity-70 tabular-nums">{{ event.time }}</span>
              <i class="fas mt-1" :class="[type(event).icon, type(event).color]" aria-hidden="true"></i>
              <div class="min-w-0">
                <div class="text-sm break-words" :class="{'line-clamp-2': isLong(event) && !expanded[event.id]}">{{ text(event) }}</div>
                <button v-if="isLong(event)" type="button" class="link link-primary text-xs" @click="toggle(event)">
                  {{ expanded[event.id] ? 'Réduire' : 'Voir tout' }}
                </button>
                <div v-if="event.source === 'email'" class="text-xs opacity-70 mt-0.5" data-testid="journal-from-email">
                  <template v-if="event.team">Équipe {{ event.team }} · </template>
                  <span class="italic">d'après l'email envoyé, compte non connu</span>
                </div>
                <div v-else class="text-xs opacity-70 mt-0.5">
                  <template v-if="event.team">Équipe {{ event.team }}</template>
                  <template v-else>Commission</template>
                  <template v-if="event.login"> · compte {{ event.login }}</template>
                  <span v-if="event.acting_admin" class="text-warning"> · via admin {{ event.acting_admin }}</span>
                </div>
              </div>
            </li>
          </ol>
        </div>
      </div>
    `,
};
