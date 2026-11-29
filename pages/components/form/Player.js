import {onError, onSuccess} from "../../../toaster.js";

export default {
    template: `
      <div class="p-4">
        <h1 class="text-2xl font-semibold text-primary mb-4">Modifier les informations du joueur</h1>
        <form @submit.prevent="submitForm" class="space-y-4">
          <div class="flex flex-col *:w-full">
            <label class="flex select-none items-center justify-between px-1 py-2">
              <span class="text-sm">Prénom</span>
            </label>
            <input v-model="form.prenom" type="text" class="input" required/>
          </div>
          <div class="flex flex-col *:w-full">
            <label class="flex select-none items-center justify-between px-1 py-2">
              <span class="text-sm">Nom</span>
            </label>
            <input v-model="form.nom" type="text" class="input" required/>
          </div>
          <div class="flex flex-col *:w-full">
            <label class="flex select-none items-center justify-between px-1 py-2">
              <span class="text-sm">Sexe</span>
            </label>
            <select v-model="form.sexe" class="select">
              <option value="M">Masculin</option>
              <option value="F">Féminin</option>
            </select>
          </div>
          <div class="flex flex-col *:w-full">
            <label class="flex select-none items-center justify-between px-1 py-2">
              <span class="text-sm">Club</span>
            </label>
            <select v-model="form.id_club" class="select">
              <option v-for="club in clubs" :key="club.id" :value="club.id">
                {{ club.nom }}
              </option>
            </select>
          </div>
          <div class="flex flex-col *:w-full">
            <label class="flex select-none items-center justify-between px-1 py-2">
              <span class="text-sm">Numéro de licence</span>
            </label>
            <input v-model="form.num_licence" type="text" class="input"/>
          </div>
          <div class="flex flex-col *:w-full">
            <label class="flex select-none items-center justify-between px-1 py-2">
              <span class="text-sm">Département d'affiliation</span>
            </label>
            <select v-model="form.departement_affiliation" class="select">
              <option value="7">07 - Ardèche</option>
              <option value="13">13 - Bouches du Rhône</option>
              <option value="83">83 - Var</option>
              <option value="84">84 - Vaucluse</option>
              <option value="0">Autres</option>
            </select>
          </div>
          <div class="flex flex-col *:w-full">
            <label class="flex select-none items-center justify-between px-1 py-2">
              <span class="text-sm">Téléphone</span>
            </label>
            <input v-model="form.telephone" type="tel" class="input"/>
          </div>
          <div class="flex flex-col *:w-full">
            <label class="flex select-none items-center justify-between px-1 py-2">
              <span class="text-sm">Email</span>
            </label>
            <input v-model="form.email" type="email" class="input"/>
          </div>
          <div class="flex flex-col *:w-full">
            <label class="flex select-none items-center justify-between px-1 py-2">
              <span class="text-sm">Téléphone secondaire</span>
            </label>
            <input v-model="form.telephone2" type="tel" class="input"/>
          </div>
          <div class="flex flex-col *:w-full">
            <label class="flex select-none items-center justify-between px-1 py-2">
              <span class="text-sm">Email secondaire</span>
            </label>
            <input v-model="form.email2" type="email" class="input"/>
          </div>
          <div class="flex flex-row-reverse gap-2">
            <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i>Enregistrer</button>
            <router-link :to="'/players'"
                         class="btn btn-error">
              <i class="fas fa-xmark"></i> Annuler
            </router-link>
          </div>
        </form>
      </div>
    `,
    data() {
        return {
            form: {},
            clubs: [],
        };
    },
    created() {
        this.fetchClubs();
        if(this.$route.params.id) {
            const playerId = this.$route.params.id;
            this.fetchPlayer(playerId);
        }
    },
    methods: {
        fetchPlayer(playerId) {
            axios
                .get("/rest/action.php/player/getMyPlayers")
                .then((response) => {
                    this.form = response.data.find((p) => p.id == playerId) || {};
                })
                .catch((error) => {
                    console.error("Erreur lors du chargement des joueurs :", error);
                });
        },
        fetchClubs() {
            axios.get("/rest/action.php/club/getClubList")
                .then((response) => {
                    this.clubs = response.data || [];
                })
                .catch((error) => {
                    console.error("Erreur lors du chargement des clubs :", error);
                });
        },
        submitForm() {
            const formData = new FormData();
            formData.append('id_team', null);
            // Espace responsable : le joueur rejoint l'équipe courante, même
            // pour un administrateur qui en est responsable (#419).
            formData.append('add_to_my_team', '1');
            for (const key in this.form) {
                switch (key) {
                    case 'id_team':
                    case 'prenom':
                    case 'nom':
                    case 'num_licence':
                    case 'date_homologation':
                    case 'sexe':
                    case 'departement_affiliation':
                    case 'id_club':
                    case 'telephone':
                    case 'email':
                    case 'telephone2':
                    case 'email2':
                    case 'id':
                        formData.append(key, this.form[key]);
                        break;
                }
            }
            axios.post('/rest/action.php/player/update_player', formData)
                .then(
                    response => {
                        onSuccess(this, response)
                        history.back();
                    }
                )
                .catch(error => {
                    onError(this, error)
                });
        },
    },
};
