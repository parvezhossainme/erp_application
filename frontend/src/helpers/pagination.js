/**
 * The 1-based serial number of a row on the current page.
 *
 * The per-page value can be the string 'All' (from BasePagination), so it is
 * converted to a number first; non-numeric values fall back to the row's
 * position in the list instead of producing NaN.
 */
export function rowNumber(index, pagination = {}) {
    const page = Number(pagination.page ?? pagination.current_page) || 1
    const perPage = Number(pagination.perPage ?? pagination.per_page)

    if (!Number.isFinite(perPage) || perPage <= 0) return index + 1

    return (page - 1) * perPage + index + 1
}
