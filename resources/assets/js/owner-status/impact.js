/**
 * The status card of a client company / contractor: says what saving a new status does to the records under it, with
 * the numbers the API counted (`status_impact`, OwnerCascade). An active owner shows what would go off; one that is off
 * shows what would come back.
 */
'use strict';

/**
 * @param {HTMLElement} box the empty list inside the card's warning
 * @param {{operational_status: string, status_impact?: object}} owner
 * @param {object} t the page's translations (impact_* sentences, impact_kinds labels)
 */
export function showStatusImpact(box, owner, t) {
  const impact = owner.status_impact;
  box.replaceChildren();
  if (!impact) return;

  const counted = (counts) =>
    Object.keys(counts)
      .map((kind) => `${t.impact_kinds[kind] || kind}: ${counts[kind]}`)
      .join(' · ');
  const total = (counts) => Object.values(counts).reduce((sum, n) => sum + n, 0);

  const line = (text) => {
    const item = document.createElement('li');
    item.textContent = text;
    box.appendChild(item);
  };

  if (owner.operational_status === 'active' || total(impact.turns_off) > 0) {
    line(`${t.impact_turns_off} ${counted(impact.turns_off)}`);
  }
  if (owner.operational_status !== 'active') {
    line(`${t.impact_brings_back} ${counted(impact.brings_back)}`);
  }
  if (impact.assets_in_projects > 0) {
    line(`${t.impact_assets_stay} ${impact.assets_in_projects}`);
  }
}
