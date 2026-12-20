import {url} from '../../../utils/basePath.js';

/**
 * Bouton de compte de la barre de navigation : un seul point d'entrée pour
 * tout ce qui dépend du profil, au lieu des boutons empilés à droite.
 *
 * Partagé par le site public (`navbar/Main.js`) et l'espace personnel
 * (`navbar/TeamLeader.js`), pour garder les mêmes repères des deux côtés.
 * Les sections dépendent des rôles, cumulables (#245) : équipe, club,
 * administration.
 */
export default {
    props: {
        /** Réponse de `session_user.php`. */
        user: {type: Object, required: true},
        /** Messages non lus de l'équipe courante. */
        unreadCount: {type: Number, default: 0},
        /** Dans l'espace personnel, les liens restent dans le routeur courant. */
        inMyPage: {type: Boolean, default: false},
    },
    template: `
      <div class="dropdown dropdown-end" data-testid="account-menu">
        <div tabindex="0" role="button" class="btn btn-ghost gap-2 px-2 normal-case" data-testid="account-menu-button"
             :aria-label="'Mon compte : ' + user.login">
          <span class="relative inline-flex items-center justify-center w-8 h-8 rounded-full bg-primary text-primary-content text-xs font-bold">
            {{ initials }}
            <span v-if="unreadCount > 0" class="absolute -top-1 -right-1 w-3 h-3 rounded-full bg-info border-2 border-base-100"
                  :title="unreadCount + ' message(s) non lu(s)'"></span>
          </span>
          <span class="max-w-40 truncate">{{ user.login }}</span>
          <span class="badge badge-sm badge-ghost">{{ roleShort }}</span>
          <i class="fas fa-chevron-down text-xs"/>
        </div>
        <div tabindex="0" class="dropdown-content bg-base-100 rounded-box z-50 mt-3 w-72 p-2 shadow-lg border border-base-content/10 max-xl:static max-xl:w-full max-xl:mt-1 max-xl:shadow-none">
          <div class="flex items-center gap-3 px-3 py-2 border-b border-base-content/10 mb-1">
            <span class="inline-flex items-center justify-center w-10 h-10 rounded-full bg-primary text-primary-content text-sm font-bold shrink-0">{{ initials }}</span>
            <div class="min-w-0">
              <div class="font-semibold truncate">{{ user.login }}</div>
              <div class="text-xs text-base-content/60">{{ roleLong }}</div>
            </div>
          </div>
          <ul class="menu menu-sm w-full p-0">
            <template v-if="hasTeam">
              <li class="menu-title">Mon équipe</li>
              <li><a :href="myPage('/dashboard')"><i class="fas fa-gauge w-4"/>Espace équipe</a></li>
              <li><a :href="myPage('/team_matchs')"><i class="fas fa-volleyball w-4"/>Mes matchs</a></li>
              <li>
                <a :href="myPage('/messages')"><i class="fas fa-envelope w-4"/>Messages
                  <span v-if="unreadCount > 0" class="badge badge-info badge-sm">{{ unreadCount }}</span></a>
              </li>
            </template>
            <template v-if="user.is_club_leader">
              <li class="menu-title">Mon club</li>
              <li><a :href="$url('/register.php')" data-testid="navbar-register"><i class="fas fa-user-plus w-4"/>Inscrire une équipe</a></li>
              <li><a :href="myPage('/club_registrations')"><i class="fas fa-file-signature w-4"/>Inscriptions du club</a></li>
              <li><a :href="myPage('/club_matchs')"><i class="fas fa-people-group w-4"/>Matchs du club</a></li>
            </template>
            <template v-if="user.is_admin && !user.is_acting_as">
              <li class="menu-title">Commission</li>
              <li><a :href="$url('/admin/')" data-testid="navbar-admin"><i class="fas fa-gear w-4"/>Administration</a></li>
            </template>
          </ul>
          <div class="border-t border-base-content/10 my-1"></div>
          <ul class="menu menu-sm w-full p-0">
            <li v-if="hasMyPage"><a :href="myPage('/preferences')"><i class="fas fa-sliders w-4"/>Préférences</a></li>
            <li><a :href="$url('/rest/action.php/usermanager/logout')" data-testid="navbar-logout"><i class="fas fa-right-from-bracket w-4"/>Déconnexion</a></li>
          </ul>
        </div>
      </div>`,
    computed: {
        hasTeam() {
            return this.user.is_team_leader === true || this.user.is_acting_as === true;
        },
        // l'espace personnel n'existe que pour les responsables (équipe ou club)
        hasMyPage() {
            return this.hasTeam || this.user.is_club_leader === true;
        },
        initials() {
            const words = String(this.user.login || '?').split(/[\s._@-]+/).filter(Boolean);
            const letters = words.length > 1 ? words[0][0] + words[1][0] : (words[0] || '?').slice(0, 2);
            return letters.toUpperCase();
        },
        roleShort() {
            if (this.user.is_admin && !this.user.is_acting_as) return 'admin';
            if (this.user.is_club_leader) return 'club';
            if (this.hasTeam) return 'équipe';
            return 'compte';
        },
        roleLong() {
            const roles = [];
            if (this.user.is_admin && !this.user.is_acting_as) roles.push('administrateur');
            if (this.user.is_club_leader) roles.push('responsable de club');
            if (this.hasTeam) roles.push("responsable d'équipe");
            const label = roles.join(', ') || 'connecté';
            return label.charAt(0).toUpperCase() + label.slice(1);
        },
    },
    methods: {
        myPage(route) {
            return url('/pages/my_page.html') + '#' + route;
        },
    },
};
