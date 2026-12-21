// "Mijn teams": de teams die de bezoeker als favoriet heeft gekozen (alleen in deze browser/app).
// Ouders met kinderen in meerdere teams kunnen er meer kiezen.

const SLEUTEL = 'vzv-mijn-teams';
const OUDE_SLEUTEL = 'vzv-mijn-team'; // vroeger maar één team

export function mijnTeams(): string[] {
  try {
    const opgeslagen = localStorage.getItem(SLEUTEL);
    if (opgeslagen) return JSON.parse(opgeslagen);
    const oud = localStorage.getItem(OUDE_SLEUTEL);
    return oud ? [oud] : [];
  } catch { return []; }
}

function bewaar(teams: string[]) {
  try {
    localStorage.setItem(SLEUTEL, JSON.stringify(teams));
    localStorage.removeItem(OUDE_SLEUTEL);
  } catch { /* opslag geblokkeerd: dan werkt het alleen niet */ }
}

export const isMijnTeam = (slug: string) => mijnTeams().includes(slug);

// Aan of uit; geeft terug of het team nu een van "mijn teams" is
export function wisselMijnTeam(slug: string): boolean {
  const teams = mijnTeams();
  const aan = !teams.includes(slug);
  bewaar(aan ? [...teams, slug] : teams.filter((t) => t !== slug));
  return aan;
}

export function verwijderMijnTeam(slug: string) {
  bewaar(mijnTeams().filter((t) => t !== slug));
}
