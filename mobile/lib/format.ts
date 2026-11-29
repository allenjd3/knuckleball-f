export function money(value: number | null | undefined): string {
  return value == null ? '—' : `$${value.toFixed(2)}`;
}

export function shortDate(iso: string | null | undefined): string {
  if (!iso) return '—';
  const date = new Date(iso);
  return Number.isNaN(date.getTime()) ? '—' : date.toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' });
}

export function cardTitle(card: { set_label: string | null; card_number: string | null; parallel: string }): string {
  const parts = [card.set_label ?? 'No set match'];
  if (card.card_number) parts.push(`#${card.card_number}`);
  if (card.parallel && card.parallel !== 'Base') parts.push(card.parallel);
  return parts.join(' · ');
}

export function capitalize(value: string): string {
  return value.charAt(0).toUpperCase() + value.slice(1);
}
