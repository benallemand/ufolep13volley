import {url} from '../../../utils/basePath.js';

/**
 * Bandeau « Vous agissez en tant que … », au-dessus de la barre de navigation.
 *
 * Un administrateur ou un responsable de club peut se mettre à la place d'une
 * équipe : le bandeau le rappelle sur toutes les pages, site public comme
 * espace personnel, et ramène au compte d'origine (administration ou espace
 * du club, selon qui a basculé).
 */
export default {
    props: {
        /** Réponse de `session_user.php`, avec `is_acting_as` et `original_admin`. */
        user: {type: Object, required: true},
    },
    template: `
      <div class="bg-warning/20 border-b border-warning/50" data-testid="acting-as-banner">
        <div class="max-w-6xl mx-auto px-4 py-2 flex flex-wrap items-center gap-2 text-sm">
          <i class="fas fa-user-secret"/>
          <span>Vous agissez en tant que <strong>{{ user.login }}</strong></span>
          <button type="button" class="btn btn-sm btn-ghost ml-auto" @click="switchBack" data-testid="acting-as-back">
            <i class="fas fa-arrow-left mr-1"/>{{ backToAdmin ? "Revenir à l'administration" : 'Revenir au compte club' }}
          </button>
        </div>
      </div>`,
    computed: {
        backToAdmin() {
            return this.user.original_admin?.is_admin === true;
        },
    },
    methods: {
        switchBack() {
            axios
                .post('/rest/action.php/usermanager/switch_back_to_admin')
                .then((response) => {
                    if (response.data.success) {
                        window.location.href = url(this.backToAdmin ? '/admin/' : '/pages/my_page.html');
                    } else {
                        alert('Erreur: ' + response.data.message);
                    }
                })
                .catch((error) => {
                    console.error('Erreur lors du retour au compte d\'origine:', error);
                    alert('Erreur de communication avec le serveur');
                });
        },
    },
};
