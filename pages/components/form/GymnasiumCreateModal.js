import {onError, onSuccess} from "../../../toaster.js";

/**
 * Ajout d'un gymnase par un responsable de club, depuis le formulaire
 * d'inscription (#542), quand le sien n'est pas dans la liste.
 *
 * La recherche propose d'abord les gymnases déjà connus (pour ne pas créer de
 * doublon), puis les équipements du recensement public des équipements
 * sportifs (Data ES, ministère des Sports) de la région : en choisir un remplit
 * le nom, l'adresse et le GPS. Sans résultat, on saisit l'adresse à la main ;
 * elle doit être complète. Le serveur refuse un gymnase qui existe déjà.
 *
 * Émet `chosen` avec l'id du gymnase (existant ou créé) et `created` à vrai
 * s'il vient d'être créé, `close` sinon.
 */
const DATA_ES_URL = 'https://equipements.sports.gouv.fr/api/explore/v2.1/catalog/datasets/data-es/records';
const VOLLEY_ACTIVITY = 'Volley-ball / Volley-ball de plage (beach-volley) / Green-Volley';
const GENERIC_WORDS = ['gymnase', 'salle', 'complexe', 'sportif', 'sportive', 'omnisports', 'multisports',
    'de', 'du', 'des', 'la', 'le', 'les', 'l', 'd'];
const NEARBY_METERS = 200;

export function normalize(value) {
    return (value || '').toString().toLowerCase()
        .normalize('NFD').replace(/[\u0300-\u036f]/g, '')
        .replace(/[^a-z0-9]+/g, ' ').trim();
}

function significantName(value) {
    return normalize(value).split(' ').filter((w) => w && !GENERIC_WORDS.includes(w)).join(' ');
}

// « COMPLEXE SPORTIF CHARREL » → « Complexe Sportif Charrel » ; un nom déjà
// en minuscules/majuscules mêlées est gardé tel quel
function titleCase(value) {
    const text = (value || '').trim().replace(/\s+/g, ' ');
    if (text !== text.toUpperCase()) {
        return text;
    }
    return text.toLowerCase().replace(/(^|[\s\-'’(])(\p{L})/gu, (m, sep, letter) => sep + letter.toUpperCase());
}

export function parseGps(gps) {
    const m = (gps || '').match(/^\s*(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)\s*$/);
    return m ? [parseFloat(m[1]), parseFloat(m[2])] : null;
}

export function distanceInMeters(a, b) {
    const rad = Math.PI / 180;
    const dlat = (b[0] - a[0]) * rad;
    const dlon = (b[1] - a[1]) * rad;
    const h = Math.sin(dlat / 2) ** 2 + Math.cos(a[0] * rad) * Math.cos(b[0] * rad) * Math.sin(dlon / 2) ** 2;
    return 2 * 6371000 * Math.asin(Math.min(1, Math.sqrt(h)));
}

// Équipement Data ES → champs du gymnase
export function fromDataEs(record) {
    const equipment = record.equip_nom || '';
    const installation = record.inst_nom || '';
    let nom = equipment;
    if (significantName(equipment).length < 4 && installation) {
        // « GYMNASE », « GYMNASE C » : le nom de l'installation est parlant
        nom = normalize(equipment) === 'gymnase' || normalize(equipment) === normalize(installation)
            ? installation : `${installation} (${equipment})`;
    }
    const coordinates = record.equip_coordonnees;
    return {
        nom: titleCase(nom),
        adresse: titleCase(record.inst_adresse || ''),
        code_postal: record.inst_cp || '',
        // « Marseille 4e Arrondissement » → « Marseille », comme les gymnases connus
        ville: (record.new_name || '').replace(/\s+\d+(er|e)\s+Arrondissement$/i, ''),
        gps: coordinates ? `${coordinates.lat},${coordinates.lon}` : '',
        data_es_id: record.equip_numero || '',
    };
}

function emptyGymnasium() {
    return {nom: '', adresse: '', code_postal: '', ville: '', gps: '', data_es_id: ''};
}

export default {
    props: {
        gymnasiums: {type: Array, default: () => []},
    },
    emits: ['close', 'chosen'],
    template: `
      <dialog class="modal modal-open" data-testid="gymnasium-create">
        <div class="modal-box max-w-2xl">
          <h3 class="font-bold text-lg mb-1">Ajouter un gymnase</h3>
          <p class="text-sm opacity-70 mb-3">
            Recherchez votre gymnase par son nom ou sa ville. La recherche porte sur les gymnases
            déjà connus du site, puis sur le recensement public des équipements sportifs.
          </p>

          <label class="input w-full">
            <i class="fas fa-magnifying-glass opacity-50"></i>
            <input type="search" v-model="query" @input="onQueryInput"
                   placeholder="ex. gymnase Coubertin Aubagne" data-testid="gymnasium-search" autofocus/>
            <span v-if="searching" class="loading loading-spinner loading-sm"></span>
          </label>

          <div v-if="knownMatches.length > 0" class="mt-3" data-testid="gymnasium-known">
            <p class="font-bold text-sm">Déjà dans la liste</p>
            <ul class="menu menu-sm w-full p-0">
              <li v-for="g in knownMatches" :key="g.id">
                <a @click="$emit('chosen', g.id, false)">
                  <i class="fas fa-check text-success"></i>{{ g.full_name }}
                  <span class="badge badge-sm badge-success">choisir</span>
                </a>
              </li>
            </ul>
          </div>

          <div v-if="results.length > 0" class="mt-3" data-testid="gymnasium-data-es">
            <p class="font-bold text-sm">Recensement des équipements sportifs</p>
            <ul class="menu menu-sm w-full p-0 max-h-60 overflow-y-auto flex-nowrap">
              <li v-for="r in results" :key="r.equip_numero">
                <a @click="pick(r)">
                  <i class="fas fa-location-dot opacity-60"></i>
                  <span>
                    <span class="font-semibold">{{ r.equip_nom }}</span> – {{ r.inst_nom }}<br/>
                    <span class="opacity-70">{{ r.inst_adresse }}, {{ r.inst_cp }} {{ r.new_name }}</span>
                  </span>
                </a>
              </li>
            </ul>
          </div>
          <p v-else-if="searchDone && query.trim().length >= 3 && !searching" class="text-sm opacity-70 mt-3">
            Aucun équipement trouvé : saisissez l'adresse ci-dessous.
          </p>
          <p v-if="searchFailed" class="text-sm text-warning mt-3">
            Le recensement des équipements sportifs ne répond pas : saisissez l'adresse ci-dessous.
          </p>

          <form class="flex flex-col gap-2 mt-4" @submit.prevent="create" data-testid="gymnasium-form">
            <p class="font-bold">Adresse du gymnase</p>
            <input type="text" v-model.trim="gymnasium.nom" class="input w-full" placeholder="Nom du gymnase"
                   required data-testid="gymnasium-nom"/>
            <input type="text" v-model.trim="gymnasium.adresse" @input="onAddressEdit" class="input w-full" placeholder="Adresse (n° et voie)"
                   required data-testid="gymnasium-adresse"/>
            <div class="grid grid-cols-3 gap-2">
              <input type="text" v-model.trim="gymnasium.code_postal" @input="onAddressEdit" class="input w-full" placeholder="Code postal"
                     required pattern="[0-9]{5}" inputmode="numeric" maxlength="5"
                     title="5 chiffres" data-testid="gymnasium-code-postal"/>
              <input type="text" v-model.trim="gymnasium.ville" @input="onAddressEdit" class="input w-full col-span-2" placeholder="Ville"
                     required data-testid="gymnasium-ville"/>
            </div>
            <p v-if="gymnasium.gps" class="text-xs opacity-60">
              <i class="fas fa-location-crosshairs mr-1"></i>GPS : {{ gymnasium.gps }}
            </p>

            <div v-if="nearby.length > 0" class="alert alert-warning text-sm" data-testid="gymnasium-nearby">
              <i class="fas fa-triangle-exclamation"></i>
              <div>
                <p class="font-bold">Un gymnase connu est tout proche : est-ce le même ?</p>
                <p v-for="n in nearby" :key="n.gymnasium.id" class="mt-1">
                  {{ n.gymnasium.full_name }} ({{ n.distance }} m)
                  <button type="button" class="btn btn-xs btn-success ml-1"
                          @click="$emit('chosen', n.gymnasium.id, false)">choisir celui-ci</button>
                </p>
              </div>
            </div>

            <div class="modal-action">
              <button type="button" class="btn btn-ghost" @click="$emit('close')">annuler</button>
              <button type="submit" class="btn btn-primary" :disabled="isLoading" data-testid="gymnasium-submit">
                <i class="fas fa-plus mr-1"></i>ajouter ce gymnase
              </button>
            </div>
          </form>
        </div>
        <div class="modal-backdrop" @click="$emit('close')"></div>
      </dialog>
    `,
    data() {
        return {
            query: '',
            results: [],
            searching: false,
            searchDone: false,
            searchFailed: false,
            gymnasium: emptyGymnasium(),
            isLoading: false,
            timer: null,
            controller: null,
        };
    },
    computed: {
        // gymnases connus dont le libellé contient tous les mots cherchés
        knownMatches() {
            const words = normalize(this.query).split(' ').filter((w) => w.length >= 2);
            if (words.length === 0) {
                return [];
            }
            return this.gymnasiums
                .filter((g) => {
                    const label = normalize(g.full_name);
                    return words.every((w) => label.includes(w));
                })
                .slice(0, 5);
        },
        nearby() {
            const here = parseGps(this.gymnasium.gps);
            if (!here) {
                return [];
            }
            return this.gymnasiums
                .map((g) => {
                    const there = parseGps(g.gps);
                    return there ? {gymnasium: g, distance: Math.round(distanceInMeters(here, there))} : null;
                })
                .filter((n) => n && n.distance < NEARBY_METERS)
                .sort((a, b) => a.distance - b.distance);
        },
    },
    methods: {
        onQueryInput() {
            clearTimeout(this.timer);
            this.timer = setTimeout(() => this.search(), 300);
        },
        search() {
            // guillemets et barres obliques retirés : le texte va dans une requête ODSQL
            const text = this.query.replace(/["\\]/g, ' ').trim();
            this.controller?.abort();
            if (text.length < 3) {
                this.results = [];
                this.searchDone = false;
                return;
            }
            const where = [
                'reg_code="93"',
                '(equip_nature="Intérieur" or equip_nature="Extérieur couvert")',
                `(equip_type_name="Salle multisports (gymnase)" or aps_name="${VOLLEY_ACTIVITY}")`,
                `search("${text}")`,
            ].join(' and ');
            const params = new URLSearchParams({
                where,
                limit: '15',
                select: 'equip_numero,equip_nom,inst_nom,inst_adresse,inst_cp,new_name,equip_coordonnees',
            });
            this.controller = new AbortController();
            this.searching = true;
            this.searchFailed = false;
            fetch(`${DATA_ES_URL}?${params}`, {signal: this.controller.signal})
                .then((r) => {
                    if (!r.ok) {
                        throw new Error(`Data ES ${r.status}`);
                    }
                    return r.json();
                })
                .then((data) => {
                    this.results = data.results || [];
                    this.searchDone = true;
                })
                .catch((error) => {
                    if (error.name !== 'AbortError') {
                        this.results = [];
                        this.searchFailed = true;
                    }
                })
                .finally(() => this.searching = false);
        },
        // l'adresse change à la main : le GPS de l'équipement choisi ne vaut plus
        onAddressEdit() {
            this.gymnasium.gps = '';
            this.gymnasium.data_es_id = '';
        },
        pick(record) {
            this.gymnasium = fromDataEs(record);
        },
        create() {
            const formData = new FormData();
            Object.entries(this.gymnasium).forEach(([key, value]) => formData.append(key, value));
            this.isLoading = true;
            axios.post('/rest/action.php/court/createGymnasiumForMyClub', formData)
                .then((response) => {
                    onSuccess(this, response);
                    this.$emit('chosen', response.data.report.id, true);
                })
                .catch((error) => onError(this, error))
                .finally(() => this.isLoading = false);
        },
    },
    beforeUnmount() {
        clearTimeout(this.timer);
        this.controller?.abort();
    },
};
