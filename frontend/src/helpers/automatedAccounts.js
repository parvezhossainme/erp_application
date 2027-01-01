import axios from 'axios'

/**
 * The configured automated debit/credit accounts (petty cash, AR, AP, ...).
 */
export async function fetchAutomatedAccounts() {
    const { data } = await axios.get('/api/automated-accounts')
    return data.success ? data.data : []
}

export function findAutomatedAccount(accounts, key) {
    return (accounts ?? []).find((account) => account.key === key) ?? null
}

export function automatedAccountId(accounts, key) {
    return findAutomatedAccount(accounts, key)?.account_id ?? null
}
