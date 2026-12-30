<template lang="html">
    <v-card class="dashboard-wrapper">
        <div class="card-header">
            <h4 class="dashboard-title">{{ $t('common.adminDashboard') }}</h4>
            <p class="dashboard-welcome">{{ $t('Welcome, {name}!', { name: auth.user.name ?? $t('Boss') }) }}</p>
        </div>

        <div class="card-body">
            <template v-if="can(['account-reports.view'])">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
                    <div>
                        <h6 class="overview-title mb-1">{{ $t('Accounting Overview') }}</h6>
                        <small class="dashboard-note d-block">
                            {{ $t('The date range applies to sales and purchases; balances are current.') }}
                        </small>
                    </div>
                    <form class="dashboard-toolbar d-flex flex-wrap align-items-end gap-2" @submit.prevent="loadSummary">
                        <div>
                            <label class="form-label mb-0 small">{{ $t('From Date') }}</label>
                            <input type="date" class="form-control form-control-sm dashboard-input" v-model="filters.from_date">
                        </div>
                        <div>
                            <label class="form-label mb-0 small">{{ $t('To Date') }}</label>
                            <input type="date" class="form-control form-control-sm dashboard-input" v-model="filters.to_date">
                        </div>
                        <v-btn type="submit" size="small" color="blue-darken-4" class="text-none" rounded="lg" :loading="loading">
                            <i class="fa-solid fa-filter me-1"></i>{{ $t('Filter') }}
                        </v-btn>
                    </form>
                </div>

                <v-progress-linear v-if="loading && !summary" indeterminate color="primary" rounded></v-progress-linear>

                <template v-if="summary">
                    <div class="row g-3">
                        <div class="col-sm-6 col-lg" v-for="(card, index) in cards" :key="card.label">
                            <v-card class="stat-card summary-card dashboard-clickable" role="button" tabindex="0"
                                :style="{ animationDelay: `${index * 45}ms` }"
                                :aria-label="$t('View details for {name}', { name: $t(card.label) })"
                                @click="openDetails(card)"
                                @keydown.enter.prevent="openDetails(card)"
                                @keydown.space.prevent="openDetails(card)">
                                <div class="stat-icon" :class="card.color"><i :class="card.icon"></i></div>
                                <div>
                                    <div class="stat-label">{{ $t(card.label) }}</div>
                                    <div class="stat-value">{{ money(card.value) }}</div>
                                </div>
                            </v-card>
                        </div>
                    </div>

                    <section class="mt-4">
                        <h6 class="overview-title mb-3">{{ $t('Activity Summary') }}</h6>
                        <div v-for="period in activityPeriods" :key="period.key" class="activity-panel mb-4">
                            <h6 class="activity-period-title">{{ $t(period.label) }}</h6>
                            <div class="row g-3">
                                <div class="col-sm-6 col-lg-4" v-for="metric in period.metrics" :key="metric.label">
                                    <v-card class="stat-card activity-card dashboard-clickable" role="button" tabindex="0"
                                        :aria-label="$t('View details for {name}', { name: $t(metric.label) })"
                                        @click="openDetails({ ...metric, periodLabel: period.label, periodKey: period.key })"
                                        @keydown.enter.prevent="openDetails({ ...metric, periodLabel: period.label, periodKey: period.key })"
                                        @keydown.space.prevent="openDetails({ ...metric, periodLabel: period.label, periodKey: period.key })">
                                        <div class="stat-icon" :class="metric.color"><i :class="metric.icon"></i></div>
                                        <div>
                                            <div class="stat-label">{{ $t(metric.label) }}</div>
                                            <div class="stat-value">{{ money(metric.value) }}</div>
                                            <small v-if="metric.count !== undefined" class="text-muted">
                                                {{ $t('{count} work orders', { count: metric.count }) }}
                                            </small>
                                        </div>
                                    </v-card>
                                </div>
                            </div>
                        </div>
                    </section>

                    <v-card class="accounts-card" v-if="summary.accounts.length > 1">
                        <div class="accounts-card-head">
                            <h6 class="mb-0">{{ $t('Account Balances') }}</h6>
                            <span class="accounts-count">{{ summary.accounts.length }}</span>
                        </div>
                        <div v-for="account in summary.accounts" :key="account.id" class="account-row">
                            <span class="account-name" :style="{ paddingLeft: `${(Number(account.depth) || 0) * 20}px` }">
                                <template v-if="Number(account.depth) > 0">↳ </template>{{ account.name }}
                                <small class="text-muted" v-if="account.account_number">({{ account.account_number }})</small>
                            </span>
                            <strong class="account-balance">{{ money(account.balance) }}</strong>
                        </div>
                    </v-card>
                </template>
            </template>

            <div v-else class="dashboard-content">
                {{ $t('Dashboard content goes here. You can add your dashboard components, charts, and statistics in this section.') }}
            </div>
        </div>

        <v-dialog v-model="detailsOpen" max-width="1200">
            <v-card class="dashboard-dialog">
                <v-card-title class="d-flex justify-content-between align-items-center dialog-title">
                    <span>{{ detailsTitle }}</span>
                    <v-btn variant="text" class="text-none" rounded="lg" @click="detailsOpen = false">{{ $t('Close') }}</v-btn>
                </v-card-title>
                <v-card-text>
                    <div v-if="detailsCard && ['sales', 'purchase'].includes(detailsCard.id)" class="text-muted small mb-3">
                        {{ detailsDateRange }}
                    </div>
                    <v-progress-linear v-if="detailsLoading" indeterminate color="primary" rounded class="mb-3"></v-progress-linear>
                    <div v-else-if="detailsData && detailsRows.length" class="table-responsive details-table-wrap">
                        <v-table density="compact">
                            <thead>
                                <tr>
                                    <th v-for="column in detailsColumns" :key="column.key" :class="{ 'text-end': column.type === 'money' }">
                                        {{ $t(column.label) }}
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="(row, index) in detailsRows" :key="row.id ?? index">
                                    <td v-for="column in detailsColumns" :key="column.key"
                                        :class="{ 'text-end': column.type === 'money' }"
                                        :style="detailsCellStyle(row, column)">
                                        {{ detailValue(row, column) }}
                                    </td>
                                </tr>
                            </tbody>
                            <tfoot v-if="detailsTotalRow">
                                <tr class="font-weight-bold">
                                    <th v-for="column in detailsColumns" :key="column.key" :class="{ 'text-end': column.type === 'money' }">
                                        {{ detailsTotalRow[column.key] ?? '' }}
                                    </th>
                                </tr>
                            </tfoot>
                        </v-table>
                    </div>
                    <div v-else-if="detailsData" class="text-center text-muted py-5">{{ $t('No records found.') }}</div>
                </v-card-text>
                <v-card-actions class="justify-content-end">
                    <v-btn color="primary" class="text-none" rounded="lg" :disabled="!detailsRows.length" @click="printDetails">
                        {{ $t('Print / Save as PDF') }}
                    </v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>
    </v-card>
</template>

<script setup>
import axios from 'axios'
import { toast } from 'vue3-toastify'
import { t } from '@/i18n'
import { useAuthStore } from '@/stores/auth'
import { usePermission } from '@/composables/usePermission'
import { usePrintable } from '@/composables/usePrintable'
import { money } from '@/views/hr/helpers'

const auth = useAuthStore()
const { can } = usePermission()

const summary = ref(null)
const loading = ref(false)
const filters = reactive({ from_date: '', to_date: '' })
const detailsOpen = ref(false)
const detailsLoading = ref(false)
const detailsCard = ref(null)
const detailsData = ref(null)
const { printTable } = usePrintable()

const cards = computed(() => [
    { id: 'sales', label: 'Total Sales', value: summary.value.total_sales, icon: 'fa-solid fa-cart-shopping', color: 'bg-primary' },
    { id: 'purchase', label: 'Total Purchase', value: summary.value.total_purchase, icon: 'fa-solid fa-truck', color: 'bg-info' },
    { id: 'receivable', label: 'Total Receivable', value: summary.value.total_receivable, icon: 'fa-solid fa-hand-holding-dollar', color: 'bg-success' },
    { id: 'payable', label: 'Total Payable', value: summary.value.total_payable, icon: 'fa-solid fa-file-invoice-dollar', color: 'bg-danger' },
    { id: 'accounts_balance', label: 'Accounts Balance', value: summary.value.accounts_balance, icon: 'fa-solid fa-building-columns', color: 'bg-warning' },
])

const activityPeriods = computed(() => {
    const activity = summary.value?.activity_summary
    if (!activity) return []

    return [
        { key: 'today', label: 'Today' },
        { key: 'this_month', label: 'This Month' },
        { key: 'this_year', label: 'This Year' },
    ].map((period) => ({
        ...period,
        metrics: [
            {
                id: 'expense',
                label: 'Expense',
                value: activity[period.key].expense,
                periodKey: period.key,
                icon: 'fa-solid fa-money-bill-transfer',
                color: 'bg-danger',
            },
            {
                id: 'collection',
                label: 'Collection',
                value: activity[period.key].collection,
                periodKey: period.key,
                icon: 'fa-solid fa-hand-holding-dollar',
                color: 'bg-success',
            },
            {
                id: 'work_orders',
                label: 'Work Orders',
                value: activity[period.key].work_orders_amount,
                count: activity[period.key].work_orders_count,
                periodKey: period.key,
                icon: 'fa-solid fa-clipboard-list',
                color: 'bg-primary',
            },
        ],
    }))
})

const detailsTitle = computed(() => {
    if (!detailsCard.value) return ''
    const title = t(detailsCard.value.label)
    return detailsCard.value.periodLabel ? `${title} - ${t(detailsCard.value.periodLabel)}` : title
})

const detailsDateRange = computed(() => {
    const from = filters.from_date || t('All dates')
    const to = filters.to_date || t('All dates')
    return `${t('From Date')}: ${from} | ${t('To Date')}: ${to}`
})

const detailColumnDefinitions = {
    sales: [
        { key: 'invoice_number', label: 'Invoice' },
        { key: 'customer_name', label: 'Customer' },
        { key: 'issue_date', label: 'Date' },
        { key: 'net_total', label: 'Net Total', type: 'money', totalKey: 'net_total' },
        { key: 'paid_amount', label: 'Paid', type: 'money', totalKey: 'paid_amount' },
        { key: 'due_amount', label: 'Due', type: 'money', totalKey: 'due_amount' },
    ],
    purchase: [
        { key: 'invoice_number', label: 'Invoice' },
        { key: 'supplier_name', label: 'Supplier' },
        { key: 'purchase_date', label: 'Date' },
        { key: 'net_total', label: 'Net Total', type: 'money', totalKey: 'net_total' },
        { key: 'vat_amount', label: 'VAT', type: 'money', totalKey: 'vat_amount' },
    ],
    receivable: [
        { key: 'name', label: 'Customer' },
        { key: 'phone', label: 'Phone' },
        { key: 'opening_balance', label: 'Opening Balance', type: 'money', totalKey: 'opening_balance' },
        { key: 'current_balance', label: 'Current Balance', type: 'money', totalKey: 'current_balance' },
    ],
    payable: [
        { key: 'name', label: 'Supplier' },
        { key: 'phone', label: 'Phone' },
        { key: 'opening_balance', label: 'Opening Balance', type: 'money', totalKey: 'opening_balance' },
        { key: 'current_balance', label: 'Current Balance', type: 'money', totalKey: 'current_balance' },
    ],
    accounts_balance: [
        { key: 'name', label: 'Account' },
        { key: 'account_number', label: 'Account Number' },
        { key: 'parent_name', label: 'Parent' },
        { key: 'balance', label: 'Balance', type: 'money', totalKey: 'balance' },
    ],
    expense: [
        { key: 'transaction_date', label: 'Date' },
        { key: 'reference_no', label: 'Reference' },
        { key: 'account_name', label: 'Expense Account' },
        { key: 'payment_account_name', label: 'Payment Account' },
        { key: 'amount', label: 'Amount', type: 'money', totalKey: 'amount' },
        { key: 'description', label: 'Description' },
    ],
    collection: [
        { key: 'transaction_date', label: 'Date' },
        { key: 'customer_name', label: 'Customer' },
        { key: 'invoice_no', label: 'Invoice' },
        { key: 'credit', label: 'Amount', type: 'money', totalKey: 'credit' },
        { key: 'notes', label: 'Notes' },
    ],
    work_orders: [
        { key: 'work_order_no', label: 'Work Order' },
        { key: 'work_title', label: 'Title' },
        { key: 'customer_name', label: 'Customer' },
        { key: 'issue_date', label: 'Date' },
        { key: 'total_amount', label: 'Total Amount', type: 'money', totalKey: 'total_amount' },
        { key: 'collected_amount', label: 'Collected', type: 'money', totalKey: 'collected_amount' },
        { key: 'due_amount', label: 'Due', type: 'money', totalKey: 'due_amount' },
    ],
}

const detailsColumns = computed(() => detailColumnDefinitions[detailsCard.value?.id] ?? [])
const detailsRows = computed(() => detailsData.value?.rows ?? [])

const detailsTotalRow = computed(() => {
    if (!detailsData.value || !detailsColumns.value.some((column) => column.totalKey)) return null
    const totals = detailsData.value.totals ?? detailsData.value
    const row = {}
    let hasTotal = false

    detailsColumns.value.forEach((column, index) => {
        if (column.totalKey) {
            let value = totals[column.totalKey]
            if (value === undefined && detailsCard.value.id === 'purchase' && column.totalKey === 'net_total') {
                value = detailsData.value.total_net_amount
            }
            if (value === undefined && detailsCard.value.id === 'purchase' && column.totalKey === 'vat_amount') {
                value = detailsData.value.total_vat
            }
            if (value === undefined && detailsCard.value.id === 'payable') {
                value = detailsData.value[`total_${column.totalKey}`]
            }
            if (value !== undefined) {
                row[column.key] = money(value)
                hasTotal = true
            }
        } else if (index === 0) {
            row[column.key] = t('Total')
        }
    })

    return hasTotal ? row : null
})

const detailValue = (row, column) => {
    const value = row[column.key]

    if (detailsCard.value?.id === 'accounts_balance' && column.key === 'name') {
        const depth = Number(row.depth) || 0
        return `${depth > 0 ? '↳ ' : ''}${value || '-'}`
    }

    return column.type === 'money' ? money(value) : value || '-'
}

const detailsCellStyle = (row, column) => {
    if (detailsCard.value?.id === 'accounts_balance' && column.key === 'name') {
        return { paddingLeft: `${16 + (Number(row.depth) || 0) * 20}px` }
    }

    return {}
}

const openDetails = async (card) => {
    detailsCard.value = card
    detailsData.value = null
    detailsOpen.value = true
    detailsLoading.value = true

    const params = { card: card.id }
    if (card.periodKey) {
        params.period = card.periodKey
    } else if (['sales', 'purchase'].includes(card.id)) {
        if (filters.from_date) params.from_date = filters.from_date
        if (filters.to_date) params.to_date = filters.to_date
    }

    try {
        const { data } = await axios.get('/api/accounting/reports/dashboard-details', { params })
        if (data.success) detailsData.value = data.data
    } catch (e) {
        toast.error(e.response?.data?.message || t('Failed to load dashboard details.'))
    } finally {
        detailsLoading.value = false
    }
}

const printDetails = () => {
    printTable({
        title: detailsTitle.value,
        columns: detailsColumns.value.map((column) => ({
            label: t(column.label),
            key: column.key,
            align: column.type === 'money' ? 'right' : 'left',
            ...(column.type === 'money' ? { format: (value) => money(value) } : {}),
        })),
        items: detailsRows.value,
        totalRow: detailsTotalRow.value,
    })
}

const loadSummary = async () => {
    loading.value = true
    try {
        const params = Object.fromEntries(Object.entries(filters).filter(([, value]) => value))
        const { data } = await axios.get('/api/accounting/reports/dashboard', { params })
        if (data.success) summary.value = data.data
    } catch (e) {
        toast.error(e.response?.data?.message || t('Failed to load dashboard.'))
    } finally {
        loading.value = false
    }
}

onMounted(() => {
    if (can(['account-reports.view'])) loadSummary()
})
</script>

<style scoped>
.dashboard-wrapper {
    margin: 15px 10px 10px;
    padding: 0 !important;
    border-radius: 12px !important;
    overflow: hidden;
}

.card-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 20px 24px;
    margin-bottom: 0;
    border-bottom: 1px solid #eef2f7;
    background: linear-gradient(135deg, #f8fafc 0%, #ffffff 70%);
}

.dashboard-title {
    margin: 0;
    font-size: 20px;
    font-weight: 700;
    color: #1f2937;
    letter-spacing: 0.1px;
}

.dashboard-welcome {
    margin: 0;
    font-size: 14px;
    color: #dc2626;
    font-weight: 600;
    text-align: right;
}

.card-body {
    padding: 18px 24px 24px;
}

.overview-title {
    font-size: 13px;
    font-weight: 700;
    color: #475569;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.dashboard-toolbar {
    background: #f8fafc;
    border: 1px solid #e8edf5;
    border-radius: 8px;
    padding: 10px 12px;
}

.dashboard-input {
    border-radius: 8px;
    border-color: #dbe3ee;
    height: 34px;
    font-size: 13px;
}

.dashboard-input:focus {
    border-color: #60a5fa;
    box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
}

.dashboard-note {
    color: #6b7280;
    font-size: 12.5px;
}

.dashboard-wrapper .v-btn {
    border-radius: 8px !important;
    letter-spacing: 0;
    transition: transform 0.15s ease, box-shadow 0.15s ease;
}

.dashboard-wrapper .v-btn:hover {
    transform: translateY(-1px);
}

.stat-card {
    display: flex;
    align-items: center;
    gap: 15px;
    padding: 18px 20px !important;
    height: 100%;
    border-radius: 12px !important;
    background: #fff;
    transition: transform 0.2s ease, box-shadow 0.2s ease, border-color 0.2s ease;
}

.stat-icon {
    width: 48px;
    height: 48px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #fff;
    font-size: 20px;
    flex-shrink: 0;
    box-shadow: 0 6px 14px rgba(15, 23, 42, 0.14);
    background-image: linear-gradient(135deg, rgba(255, 255, 255, 0.22), rgba(255, 255, 255, 0));
}

.stat-label {
    font-size: 12.5px;
    font-weight: 500;
    color: #6b7280;
    letter-spacing: 0.2px;
    margin-bottom: 2px;
}

.stat-value {
    font-size: 22px;
    font-weight: 700;
    color: #111827;
    line-height: 1.2;
    font-variant-numeric: tabular-nums;
}

.summary-card {
    animation: dashboard-fade-up 0.35s ease backwards;
}

@keyframes dashboard-fade-up {
    from {
        opacity: 0;
        transform: translateY(8px);
    }
    to {
        opacity: 1;
        transform: none;
    }
}

.activity-panel {
    background: #f8fafc;
    border: 1px solid #edf1f7;
    border-radius: 12px;
    padding: 14px 16px 16px;
}

.activity-period-title {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 12px;
    font-size: 13px;
    font-weight: 700;
    color: #334155;
    letter-spacing: 0.4px;
    text-transform: uppercase;
}

.activity-period-title::before {
    content: "";
    width: 4px;
    height: 14px;
    border-radius: 4px;
    background: #2563eb;
}

.activity-card {
    padding: 14px 16px !important;
    box-shadow: 0 1px 6px rgba(15, 23, 42, 0.04);
}

.activity-card .stat-icon {
    width: 42px;
    height: 42px;
    border-radius: 10px;
    font-size: 18px;
}

.activity-card .stat-value {
    font-size: 19px;
}

.accounts-card {
    margin-top: 16px;
    padding: 18px 20px !important;
    border-radius: 12px !important;
}

.accounts-card-head {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 8px;
}

.accounts-card-head h6 {
    font-size: 15px;
    font-weight: 700;
    color: #1f2937;
}

.accounts-count {
    padding: 2px 10px;
    border-radius: 999px;
    background: #eff6ff;
    color: #1d4ed8;
    font-size: 12px;
    font-weight: 600;
}

.account-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    padding: 10px 12px;
    border-radius: 10px;
    border-bottom: 1px solid #f1f5f9;
    color: #334155;
    font-size: 14px;
    transition: background 0.18s ease;
}

.account-row:last-child {
    border-bottom: 0;
}

.account-row:hover {
    background: #f5f8ff;
}

.account-name {
    min-width: 0;
}

.account-balance {
    color: #111827;
    font-variant-numeric: tabular-nums;
}

.dashboard-dialog {
    border-radius: 12px !important;
    overflow: hidden;
}

.dialog-title {
    padding: 18px 22px;
    border-bottom: 1px solid #eef2f7;
    font-size: 16px;
    font-weight: 700;
    color: #1f2937;
}

.details-table-wrap {
    border: 1px solid #e9eef5;
    border-radius: 8px;
    overflow: hidden;
}

.details-table-wrap :deep(thead th) {
    background: #f8fafc;
    color: #475569;
    font-size: 12px;
    font-weight: 600;
    letter-spacing: 0.3px;
    text-transform: uppercase;
}

.details-table-wrap :deep(tbody tr:hover) {
    background: #f5f8ff;
}

.details-table-wrap :deep(tfoot th) {
    background: #f8fafc;
    border-top: 1px solid #e2e8f0;
}

.dashboard-clickable {
    cursor: pointer;
}

.dashboard-clickable:hover,
.dashboard-clickable:focus-visible {
    transform: translateY(-2px);
    box-shadow: 0 4px 14px rgba(0, 0, 0, 0.16);
    outline: none;
}

.dashboard-clickable:focus-visible {
    outline: 2px solid rgba(37, 99, 235, 0.45);
    outline-offset: 2px;
}
</style>
