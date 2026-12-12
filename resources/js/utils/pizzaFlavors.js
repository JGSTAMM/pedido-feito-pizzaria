/**
 * Aggregates repeated pizza flavor names into clean fraction entries while preserving order.
 *
 * Examples:
 * - ['Calabresa'] -> [{ name: 'Calabresa', count: 1, total: 1, fraction: null, label: 'Calabresa' }]
 * - ['Calabresa', 'Calabresa'] -> [{ name: 'Calabresa', count: 2, total: 2, fraction: null, label: 'Calabresa' }]
 * - ['Calabresa', 'Mussarela'] -> [1/2 Calabresa, 1/2 Mussarela]
 * - ['Calabresa', 'Calabresa', 'Mussarela'] -> [2/3 Calabresa, 1/3 Mussarela]
 */
export function aggregatePizzaFlavors(flavorNames) {
    const cleanList = Array.isArray(flavorNames)
        ? flavorNames.map((n) => String(n || '').trim()).filter(Boolean)
        : [];

    const total = cleanList.length;
    if (total === 0) return [];

    const grouped = new Map();
    for (const name of cleanList) {
        const key = name.toLowerCase();
        const existing = grouped.get(key);
        if (existing) {
            existing.count += 1;
        } else {
            grouped.set(key, { name, count: 1 });
        }
    }

    return Array.from(grouped.values()).map(({ name, count }) => {
        const isWhole = count === total;
        const fraction = isWhole ? null : `${count}/${total}`;
        return {
            name,
            count,
            total,
            fraction,
            label: fraction ? `${fraction} ${name}` : name,
        };
    });
}

/**
 * Formats an array of pizza flavor names into a single comma-separated summary string.
 */
export function formatPizzaFlavorsSummary(flavorNames, separator = ', ') {
    return aggregatePizzaFlavors(flavorNames)
        .map((entry) => entry.label)
        .join(separator);
}
