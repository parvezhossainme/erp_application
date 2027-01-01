/**
 * Account dropdown helpers: turn a flat list of ledger accounts (including
 * group parents) into a depth-first hierarchy so parent accounts render as
 * non-selectable headers with their children nested underneath.
 */
export function buildAccountHierarchy(accounts) {
    const byId = new Map(accounts.map((account) => [account.id, account]))
    const childrenByParent = new Map()
    const roots = []

    for (const account of accounts) {
        const parent = account.parent_id ? byId.get(account.parent_id) : null

        if (parent && parent.id !== account.id) {
            if (!childrenByParent.has(parent.id)) {
                childrenByParent.set(parent.id, [])
            }
            childrenByParent.get(parent.id).push(account)
        } else {
            roots.push(account)
        }
    }

    const ordered = []
    const visited = new Set()

    const walk = (account, depth) => {
        if (visited.has(account.id)) {
            return
        }

        visited.add(account.id)

        const isSelectable = account.is_selectable ?? (
            Boolean(account.is_transaction) && !account.is_closed && !account.has_children
        )

        ordered.push({ ...account, depth, is_selectable: isSelectable })

        for (const child of childrenByParent.get(account.id) ?? []) {
            walk(child, depth + 1)
        }
    }

    for (const root of roots) {
        walk(root, 0)
    }

    return ordered
}

/**
 * Groups ledger accounts by their account type (Asset, Liability, Expense, ...)
 * for <optgroup> dropdowns, in parent-then-children order.
 */
export function groupAccountsByType(accounts) {
    const groups = new Map()

    for (const account of buildAccountHierarchy(accounts)) {
        const type = account.account_type || 'Other'
        if (!groups.has(type)) groups.set(type, [])
        groups.get(type).push(account)
    }

    return [...groups].map(([type, items]) => ({ type, accounts: items }))
}

/**
 * Indent an account option according to its depth in the hierarchy.
 */
export function accountOptionText(account, separator = ' - ') {
    const indent = '\u00A0\u00A0\u00A0'.repeat(account.depth ?? 0)
    const number = account.account_number ? `${account.account_number}${separator}` : ''

    return `${indent}${number}${account.name}`
}
