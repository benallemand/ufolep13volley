/**
 * brackets-viewer est servi par notre build, à la version figée par
 * package-lock.json (issue #496). Avant, le CDN jsdelivr en `@latest` : un
 * script tiers sans version, qui s'exécutait tel que publié. Le fichier
 * précompilé définit `window.bracketsViewer` ; on le charge donc par une
 * balise script, comme avant, et non comme module.
 */
import viewerScriptUrl from 'brackets-viewer/dist/brackets-viewer.min.js?url';
import viewerCssUrl from 'brackets-viewer/dist/brackets-viewer.min.css?url';

export default {
    template: `
      <div>
        <!-- Chargement des ressources brackets-viewer.js -->
        <div v-if="!libraryLoaded" class="flex justify-center items-center p-8">
          <div class="loading loading-spinner loading-lg"></div>
          <span class="ml-2">Chargement de l'arbre de tournoi...</span>
        </div>

        <!-- Container pour brackets-viewer -->
        <div
          :id="containerId"
          class="brackets-viewer"
          v-show="libraryLoaded"
          style="--match-width: 220px; --round-margin: 50px;"
        ></div>
        
        <!-- Message si pas de données -->
        <div v-if="libraryLoaded && !hasValidData" class="alert alert-info">
          <i class="fas fa-info-circle"></i>
          <span>Aucune donnée de phase finale disponible pour le moment.</span>
        </div>

        <!-- Modal pour les détails du match -->
        <div v-if="selectedMatch" class="modal modal-open">
          <div class="modal-box max-w-2xl">
            <h3 class="font-bold text-lg mb-4">Détails du match</h3>
            
            <!-- Informations générales -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-6">
              <div class="text-center">
                <h4 class="font-semibold text-lg">{{ selectedMatch.equipe_dom }}</h4>
                <div class="text-3xl font-bold" :class="{ 'text-success': isWinnerTeam(selectedMatch, 'dom') }">
                  {{ selectedMatch.score_equipe_dom || 0 }}
                </div>
              </div>
              <div class="text-center">
                <h4 class="font-semibold text-lg">{{ selectedMatch.equipe_ext }}</h4>
                <div class="text-3xl font-bold" :class="{ 'text-success': isWinnerTeam(selectedMatch, 'ext') }">
                  {{ selectedMatch.score_equipe_ext || 0 }}
                </div>
              </div>
            </div>

            <!-- Scores des sets -->
            <div v-if="hasSetScores(selectedMatch)" class="mb-6">
              <h4 class="font-semibold mb-3">Scores par set</h4>
              <div class="overflow-x-auto">
                <table class="table table-compact w-full">
                  <thead>
                    <tr>
                      <th>Set</th>
                      <th class="text-center">{{ selectedMatch.equipe_dom }}</th>
                      <th class="text-center">{{ selectedMatch.equipe_ext }}</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="(set, index) in getSetDetails(selectedMatch)" :key="index">
                      <td class="font-medium">Set {{ index + 1 }}</td>
                      <td class="text-center font-bold" 
                          :class="{ 'text-success': set.domWin, 'text-error': !set.domWin && set.extWin }">
                        {{ set.domScore }}
                      </td>
                      <td class="text-center font-bold" 
                          :class="{ 'text-success': set.extWin, 'text-error': !set.extWin && set.domWin }">
                        {{ set.extScore }}
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>

            <!-- Informations supplémentaires -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-6">
              <div v-if="selectedMatch.date_reception">
                <strong>Date :</strong> {{ selectedMatch.date_reception }}
              </div>
              <div v-if="selectedMatch.heure_reception">
                <strong>Heure :</strong> {{ selectedMatch.heure_reception }}
              </div>
              <div v-if="selectedMatch.gymnasium">
                <strong>Lieu :</strong> {{ selectedMatch.gymnasium }}
              </div>
              <div v-if="selectedMatch.journee">
                <strong>Phase :</strong> {{ selectedMatch.journee }}
              </div>
            </div>

            <!-- Actions -->
            <div class="modal-action">
              <button class="btn" @click="closeMatchDetails">Fermer</button>
            </div>
          </div>
          <div class="modal-backdrop" @click="closeMatchDetails"></div>
        </div>
      </div>
    `,
    props: {
        matches: {
            type: Array,
            default: () => []
        },
        tournamentType: {
            type: String,
            default: 'single_elimination'
        }
    },
    data() {
        return {
            libraryLoaded: false,
            containerId: `bracket-container-${Math.random().toString(36).substr(2, 9)}`,
            hasValidData: false,
            selectedMatch: null
        };
    },
    watch: {
        matches: {
            handler() {
                if (this.libraryLoaded) {
                    this.renderBracket();
                }
            },
            deep: true
        }
    },
    async mounted() {
        await this.loadBracketsViewer();
        this.injectCustomCSS();
        this.renderBracket();
    },
    methods: {
        async loadBracketsViewer() {
            try {
                // Charger le CSS
                if (!document.querySelector('link[data-brackets-viewer]')) {
                    const cssLink = document.createElement('link');
                    cssLink.rel = 'stylesheet';
                    cssLink.href = viewerCssUrl;
                    cssLink.dataset.bracketsViewer = '';
                    document.head.appendChild(cssLink);
                }

                // Charger le JS si pas déjà chargé
                if (!window.bracketsViewer) {
                    await this.loadScript(viewerScriptUrl);
                }

                this.libraryLoaded = true;
            } catch (error) {
                console.error('Erreur lors du chargement de brackets-viewer:', error);
            }
        },

        injectCustomCSS() {
            // Vérifier si le CSS personnalisé est déjà injecté
            if (document.querySelector('#brackets-viewer-custom-css')) {
                return;
            }

            // Créer et injecter le CSS personnalisé
            const customCSS = document.createElement('style');
            customCSS.id = 'brackets-viewer-custom-css';
            customCSS.textContent = `
                .brackets-viewer .participant .name {
                    overflow: visible !important;
                    white-space: normal !important;
                    text-overflow: unset !important;
                    word-break: break-word;
                    line-height: 1.3;
                }
            `;
            document.head.appendChild(customCSS);
        },

        loadScript(src) {
            return new Promise((resolve, reject) => {
                const script = document.createElement('script');
                script.src = src;
                script.onload = resolve;
                script.onerror = reject;
                document.head.appendChild(script);
            });
        },

        renderBracket() {
            if (!this.libraryLoaded || !window.bracketsViewer || !this.matches.length) {
                this.hasValidData = false;
                return;
            }

            try {
                const bracketData = this.convertToBracketFormat();
                
                if (!bracketData.participants.length || !bracketData.matches.length) {
                    this.hasValidData = false;
                    return;
                }

                this.hasValidData = true;

                // Render avec brackets-viewer
                window.bracketsViewer.render(bracketData, {
                    selector: `#${this.containerId}`,
                    clear: true,
                    customRoundName: (info) => {
                        // Personnaliser les noms des rounds
                        const roundNames = {
                            1: '1/8 de finale',
                            2: '1/4 de finale', 
                            3: '1/2 finale',
                            4: 'Finale'
                        };
                        return roundNames[info.roundNumber] || `Round ${info.roundNumber}`;
                    },
                    onMatchClick: (match) => {
                        // Action lors du clic sur un match
                        this.showMatchDetails(match);
                    }
                });
                
                // Injecter date et tooltips après rendu
                this.$nextTick(() => {
                    this.applyMatchDates();
                    this.applyTooltips();
                });

            } catch (error) {
                console.error('Erreur lors du rendu du bracket:', error);
                this.hasValidData = false;
            }
        },

        convertToBracketFormat() {
            // Extraire les participants uniques et leurs tooltips
            const participantsMap = new Map();
            // On conserve le 1er libellé non vide rencontré pour un nom donné :
            // un tour ultérieur sans libellé (ex. placeholder de finale) ne doit pas
            // écraser la position de poule déjà connue.
            const setTooltip = (name, tooltip) => {
                if (tooltip || !participantsMap.has(name)) {
                    participantsMap.set(name, tooltip || '');
                }
            };
            this.matches.forEach(match => {
                if (match.equipe_dom) setTooltip(match.equipe_dom, match.tooltip_dom);
                if (match.equipe_ext) setTooltip(match.equipe_ext, match.tooltip_ext);
            });

            const participants = Array.from(participantsMap.entries()).map(([name, tooltip], index) => ({
                id: index + 1,
                tournament_id: 1,
                name: tooltip ? `${name}` : name
            }));
            
            // Store tooltips for later use
            this.participantTooltips = Object.fromEntries(participantsMap);

            // Construire un index clé(noms triés) → match pour l'injection de date
            this.matchByParticipantKey = new Map();
            this.matches.forEach(match => {
                if (match.equipe_dom && match.equipe_ext && match.date_reception) {
                    const key = [match.equipe_dom, match.equipe_ext].sort().join('||');
                    this.matchByParticipantKey.set(key, match);
                }
            });

            // Créer un mapping nom -> id
            const nameToId = {};
            participants.forEach(p => {
                nameToId[p.name] = p.id;
            });

            // Convertir les matchs
            const matches = this.matches.map((match, index) => {
                const score1 = this.getMatchScore(match, 'dom');
                const score2 = this.getMatchScore(match, 'ext');
                const result1 = this.getMatchResult(match, 'dom');
                const result2 = this.getMatchResult(match, 'ext');
                
                const opponent1 = match.equipe_dom ? {
                    id: nameToId[match.equipe_dom],
                    ...(score1 !== undefined && { score: score1 }),
                    ...(result1 !== null && { result: result1 })
                } : null;

                const opponent2 = match.equipe_ext ? {
                    id: nameToId[match.equipe_ext],
                    ...(score2 !== undefined && { score: score2 }),
                    ...(result2 !== null && { result: result2 })
                } : null;

                return {
                    id: index + 1,
                    number: index + 1,
                    stage_id: 1,
                    group_id: 1,
                    round_id: this.getRoundId(match.journee),
                    child_count: 0,
                    status: this.getMatchStatus(match),
                    opponent1: opponent1,
                    opponent2: opponent2
                };
            });

            // Créer la structure de stage
            const stages = [{
                id: 1,
                tournament_id: 1,
                name: 'Phase finale',
                type: 'single_elimination',
                number: 1,
                settings: {}
            }];

            return {
                stages: stages,
                matches: matches,
                matchGames: [], // Pas de games séparés pour le volleyball
                participants: participants
            };
        },

        getRoundId(journee) {
            if (!journee) return 1;
            const journeeLower = journee.toLowerCase();
            
            if (journeeLower.includes('1/8')) return 1;
            if (journeeLower.includes('1/4') || journeeLower.includes('quart')) return 2;
            if (journeeLower.includes('1/2') || journeeLower.includes('demi')) return 3;
            if (journeeLower.includes('finale')) return 4;
            
            return 1;
        },

        getMatchScore(match, team) {
            const val = team === 'dom' ? match.score_equipe_dom : match.score_equipe_ext;
            return (val !== undefined && val !== null) ? val : undefined;
        },

        getMatchResult(match, team) {
            const dom = match.score_equipe_dom;
            const ext = match.score_equipe_ext;
            if (dom == null || ext == null) return null;

            const scoreDom = parseInt(dom);
            const scoreExt = parseInt(ext);
            if (scoreDom === scoreExt) return null;

            if (team === 'dom') {
                return scoreDom > scoreExt ? 'win' : 'loss';
            } else {
                return scoreExt > scoreDom ? 'win' : 'loss';
            }
        },

        getMatchStatus(match) {
            const dom = match.score_equipe_dom;
            const ext = match.score_equipe_ext;
            return (dom != null && ext != null) ? 4 : 2; // 4=Completed, 2=Ready
        },

        showMatchDetails(bracketMatch) {
            // Retrouver le match original UFOLEP à partir du match brackets-viewer
            const originalMatch = this.findOriginalMatch(bracketMatch);
            if (originalMatch) {
                this.selectedMatch = originalMatch;
            }
        },

        findOriginalMatch(bracketMatch) {
            // Trouver le match original basé sur les participants
            if (!bracketMatch.opponent1 || !bracketMatch.opponent2) return null;
            
            const participant1Name = this.getParticipantName(bracketMatch.opponent1.id);
            const participant2Name = this.getParticipantName(bracketMatch.opponent2.id);
            
            return this.matches.find(match => 
                (match.equipe_dom === participant1Name && match.equipe_ext === participant2Name) ||
                (match.equipe_dom === participant2Name && match.equipe_ext === participant1Name)
            );
        },

        getParticipantName(participantId) {
            // Retrouver le nom du participant à partir de son ID
            const participantsSet = new Set();
            this.matches.forEach(match => {
                if (match.equipe_dom) participantsSet.add(match.equipe_dom);
                if (match.equipe_ext) participantsSet.add(match.equipe_ext);
            });

            const participants = Array.from(participantsSet);
            return participants[participantId - 1]; // Les IDs commencent à 1
        },

        closeMatchDetails() {
            this.selectedMatch = null;
        },

        isWinnerTeam(match, team) {
            if (match.score_equipe_dom === undefined || match.score_equipe_ext === undefined) return false;
            
            const scoreDom = parseInt(match.score_equipe_dom);
            const scoreExt = parseInt(match.score_equipe_ext);
            
            if (scoreDom === scoreExt) return false;

            if (team === 'dom') {
                return scoreDom > scoreExt;
            } else {
                return scoreExt > scoreDom;
            }
        },

        hasSetScores(match) {
            return match.set_1_dom !== undefined && match.set_1_ext !== undefined &&
                   (match.set_1_dom > 0 || match.set_1_ext > 0);
        },

        getSetDetails(match) {
            const sets = [];
            for (let i = 1; i <= 5; i++) {
                const domScore = match[`set_${i}_dom`];
                const extScore = match[`set_${i}_ext`];
                
                if (domScore !== undefined && extScore !== undefined && (domScore > 0 || extScore > 0)) {
                    sets.push({
                        domScore: domScore,
                        extScore: extScore,
                        domWin: domScore > extScore,
                        extWin: extScore > domScore
                    });
                }
            }
            return sets;
        },

        formatMatchDate(date) {
            if (!date) return '';
            return new Date(date).toLocaleDateString('fr-FR', {
                weekday: 'long',
                day: '2-digit',
                month: '2-digit',
                year: 'numeric'
            });
        },
        
        applyMatchDates() {
            const container = document.getElementById(this.containerId);
            if (!container) return;

            container.querySelectorAll('.match').forEach(el => {
                if (el.querySelector('.match-date-display')) return; // déjà injecté

                const nameEls = el.querySelectorAll('.participant .name');
                if (nameEls.length < 2) return;

                // Lire uniquement les nœuds texte directs (ignorer les <small> ajoutés ensuite)
                const getText = (nameEl) => Array.from(nameEl.childNodes)
                    .filter(n => n.nodeType === 3) // TEXT_NODE
                    .map(n => n.textContent)
                    .join('')
                    .trim();

                const team1Name = getText(nameEls[0]);
                const team2Name = getText(nameEls[1]);
                
                let match = null;

                // 1. Essayer de trouver dans matchByParticipantKey (pour les 1/8)
                if (this.matchByParticipantKey && this.matchByParticipantKey.size) {
                    const key = [team1Name, team2Name].sort().join('||');
                    match = this.matchByParticipantKey.get(key);
                }

                // 2. Si pas trouvé, chercher directement dans this.matches (pour 1/4, 1/2, finale)
                if (!match) {
                    match = this.matches.find(m => {
                        if (!m.date_reception) return false;
                        
                        // Nettoyer les noms (retirer les icônes 🏠)
                        const cleanDom = m.equipe_dom ? m.equipe_dom.replace('🏠 ', '').trim() : '';
                        const cleanExt = m.equipe_ext ? m.equipe_ext.replace('🏠 ', '').trim() : '';
                        
                        // Comparer avec les noms affichés (nettoyés aussi)
                        const cleanTeam1 = team1Name.replace('🏠 ', '').trim();
                        const cleanTeam2 = team2Name.replace('🏠 ', '').trim();
                        
                        return (cleanDom === cleanTeam1 && cleanExt === cleanTeam2) ||
                               (cleanDom === cleanTeam2 && cleanExt === cleanTeam1);
                    });
                }

                if (!match || !match.date_reception) return;

                const dateEl = document.createElement('div');
                dateEl.className = 'match-date-display';
                dateEl.style.cssText = 'text-align:center;font-size:0.72em;color:#6b7280;padding:2px 4px;border-top:1px solid #e5e7eb;margin-top:2px;';
                dateEl.textContent = match.date_reception;
                el.appendChild(dateEl);
            });
        },

        applyTooltips() {
            // Add position labels as small text next to participant names
            if (!this.participantTooltips) return;
            
            const container = document.getElementById(this.containerId);
            if (!container) return;
            
            // Find all participant name elements
            const participantElements = container.querySelectorAll('.participant .name');
            participantElements.forEach(el => {
                const name = el.textContent.trim();
                const tooltip = this.participantTooltips[name];
                if (tooltip && !el.querySelector('.position-label')) {
                    // Add small text after the team name
                    const small = document.createElement('small');
                    small.className = 'position-label';
                    small.style.cssText = 'display: block; font-size: 0.7em; opacity: 0.7; font-weight: normal;';
                    small.textContent = tooltip;
                    el.appendChild(small);
                }
            });
        }
    },

    beforeUnmount() {
        // Nettoyer le container si nécessaire
        const container = document.getElementById(this.containerId);
        if (container) {
            container.innerHTML = '';
        }
    }
};
