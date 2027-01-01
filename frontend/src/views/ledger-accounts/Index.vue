<template lang="html">
    <Breadcrumb title="Chart of Accounts" buttonText="Add Account" :buttonLink="{ name: 'admin_ledger_account_add' }"
        buttonIcon="fa-solid fa-book">
        <template #actions>
            <button v-if="can(['ledger-accounts.update'])" type="button" class="primary-button border-0"
                @click="automatedDialogOpen = true">
                <i class="fa-solid fa-sliders me-1"></i>{{ $t('Automated Accounts') }}
            </button>
        </template>
    </Breadcrumb>

    <div class="main-content-wrapper mt-4">
        <div class="container-fluid">
            <!-- Table Card -->
            <v-card style="padding: 5px; margin-top: 15px;">
                <div class="row">
                    <div class="col-md-12 mb-2">
                        <div class="ledger-filter-row">
                            <input type="text" class="form-control ledger-search" v-model="filters.search"
                                :placeholder="$t('Search name, number or type')" />
                            <select class="form-select" v-model="filters.is_closed">
                                <option value="">{{ $t('Open & Closed') }}</option>
                                <option value="0">{{ $t('Open only') }}</option>
                                <option value="1">{{ $t('Closed only') }}</option>
                            </select>
                            <select class="form-select" v-model="filters.account_type_id">
                                <option value="">{{ $t('All Types') }}</option>
                                <option v-for="type in accountTypes" :key="type.id" :value="type.id">
                                    {{ $t(type.name) }}
                                </option>
                            </select>
                            <select class="form-select ledger-transaction-filter" v-model="filters.is_transaction">
                                <option value="">{{ $t('Groups & Transaction') }}</option>
                                <option value="0">{{ $t('Groups only') }}</option>
                                <option value="1">{{ $t('Transaction only') }}</option>
                            </select>
                            <select class="form-select" v-model="filters.active_status">
                                <option value="">{{ $t('All Status') }}</option>
                                <option value="1">{{ $t('Active') }}</option>
                                <option value="0">{{ $t('Inactive') }}</option>
                            </select>
                        </div>
                    </div>

                    <!-- Data Table START -->
                    <v-table class="custom-bordered">
                        <thead>
                            <tr>
                                <th class="text-left">{{ $t('S.N') }}</th>
                                <th class="text-left">{{ $t('Type') }}</th>
                                <th class="text-left">{{ $t('Acc. Name') }}</th>
                                <th class="text-left">{{ $t('Number') }}</th>
                                <th class="text-left">{{ $t('Parent') }}</th>
                                <th class="text-left">{{ $t('Opening') }}</th>
                                <th class="text-right">{{ $t('Amount') }}</th>
                                <th class="text-center">{{ $t('Predefined') }}</th>
                                <th class="text-center">{{ $t('Status') }}</th>
                                <th class="text-left">{{ $t('Created By') }}</th>
                                <th class="text-center">{{ $t('Approval') }}</th>
                                <th class="text-center">{{ $t('Manage') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-if="loading">
                                <td colspan="12" class="text-center py-4">
                                    <v-progress-linear indeterminate color="primary" size="30"></v-progress-linear>
                                    {{ $t('Loading...') }}
                                </td>
                            </tr>
                            <tr v-else-if="!items.length">
                                <td colspan="12" class="text-center py-4">{{ $t('No data available in table') }}</td>
                            </tr>
                            <tr v-else v-for="(item, index) in items" :key="item.id">
                                <td>{{ rowNumber(index, pagination) }}</td>
                                <td>
                                    <span class="badge bg-primary p-2 w-100">{{ $t(item.account_type) }}</span>
                                </td>
                                <td :style="{ paddingLeft: `${item.sibling_level * 20 + 16}px` }">
                                    <span :class="{ 'fw-bold': !item.is_transaction }">{{ item.name }}</span>
                                </td>
                                <td>{{ item.account_number || $t('N/A') }}</td>
                                <td>{{ item.parent_name || $t('N/A') }}</td>
                                <td>{{ item.opening_date ? new Date(item.opening_date).toLocaleDateString() : 'N/A' }}</td>
                                <td class="text-right">
                                    <span v-if="!item.is_transaction" class="group-balance-placeholder"
                                        :title="$t('Group account — balance rolls up to child accounts')">—</span>
                                    <template v-else>{{ Number(item.balance ?? 0).toFixed(2) }}</template>
                                </td>
                                <td class="text-center">{{ $t(item.is_predefined ? 'Yes' : 'No') }}</td>
                                <td class="text-center">
                                    <span :class="item.active_status ? 'badge bg-success' : 'badge bg-secondary'">
                                        {{ $t(item.active_status ? 'Active' : 'Inactive') }}
                                    </span>
                                </td>
                                <td><CreatedInfo :name="item.created_by_name" :at="item.created_at" :fallback="$t('Default')" /></td>
                                <td class="text-center">
                                    <ApprovalBadge :approved-by="item.approved_by" :approved-at="item.approved_at"
                                        :approved-by-name="item.approved_by_name" />
                                </td>
                                <td class="text-center">
                                    <v-menu>
                                        <template v-slot:activator="{ props }">
                                            <button type="button" class="table-action-button" v-bind="props">
                                                <i class="fa-solid fa-bars"></i>
                                            </button>
                                        </template>
                                        <ul class="table-action-menu">
                                            <li class="menu-item"
                                                v-if="!item.approved_at && can(['ledger-accounts.approve'])">
                                                <button type="button" class="menu-link"
                                                    @click="approve(item, 'account')">
                                                    {{ $t('Approve') }}
                                                </button>
                                            </li>
                                            <li class="menu-item">
                                                <router-link
                                                    :to="{ name: 'admin_ledger_account_edit', params: { id: item.id } }"
                                                    class="menu-link">
                                                    {{ $t('Edit') }}
                                                </router-link>
                                            </li>
                                            <li class="menu-item" v-if="!item.is_predefined">
                                                <button type="button" class="menu-link" @click="handleDelete(item)">
                                                    {{ $t('Delete') }}
                                                </button>
                                            </li>
                                            <li class="menu-item" v-if="!item.approved_at && !item.is_predefined && can(['ledger-accounts.delete'])">
                                                <button type="button" class="menu-link text-danger" @click="permanentDelete(item, 'account')">
                                                    {{ $t('permanentDelete.action') }}
                                                </button>
                                            </li>
                                        </ul>
                                    </v-menu>
                                </td>
                            </tr>
                        </tbody>
                    </v-table>
                    <!-- Data Table END -->

                    <BasePagination :current-page="pagination.page" :per-page="pagination.perPage"
                        :total="pagination.total" :last-page="pagination.lastPage" @page-change="changePage"
                        @per-page-change="changePerPage" />
                </div>
            </v-card>
        </div>
    </div>

    <AutomatedAccountsDialog v-model="automatedDialogOpen" @saved="fetchData" />
</template>
<script setup>
import CreatedInfo from '@/components/common/CreatedInfo.vue';
import { rowNumber } from '@/helpers/pagination';
import axios from 'axios';
import Swal from 'sweetalert2';
import { toast } from 'vue3-toastify';
import ApprovalBadge from '@/components/common/ApprovalBadge.vue';
import BasePagination from '@/components/common/BasePagination.vue';
import Breadcrumb from '@/components/common/Breadcrumb.vue';
import AutomatedAccountsDialog from '@/components/ledger-accounts/AutomatedAccountsDialog.vue';
import { useApproval } from '@/composables/useApproval';
import { usePermanentDelete } from '@/composables/usePermanentDelete';
import { useFetch } from '@/composables/useFetch';
import { usePaginatedFetch } from '@/composables/usePaginatedFetch';
import { usePermission } from '@/composables/usePermission';
import { t } from '@/i18n';

const { can } = usePermission()

const automatedDialogOpen = ref(false)

const {
    items,
    loading,
    filters,
    pagination,
    fetchData,
    changePage,
    changePerPage,
} = usePaginatedFetch('/api/ledger-accounts', {
    search: '',
    account_type_id: '',
    is_transaction: '',
    active_status: '1',
    is_closed: '0',
}, { perPage: 50 })

const { items: accountTypes, fetchData: loadAccountTypes } = useFetch('/api/account-types')

watch(() => [filters.search, filters.account_type_id, filters.is_transaction, filters.active_status, filters.is_closed], fetchData)

const { approve } = useApproval('/api/ledger-accounts', () => fetchData())
const { permanentDelete } = usePermanentDelete('/api/ledger-accounts', () => fetchData())

const handleDelete = async (item) => {
    const result = await Swal.fire({
        title: t('Are you sure?'),
        text: t('Delete account "{name}"?', { name: item.name }),
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: t('Yes, delete'),
        cancelButtonText: t('Cancel'),
    })

    if (!result.isConfirmed) return

    try {
        const resp = await axios.delete(`/api/ledger-accounts/${item.id}`)
        if (resp.data.success) {
            toast.success(resp.data.message)
            fetchData()
        }
    } catch (e) {
        // Predefined accounts, accounts with children, or with posted entries cannot be deleted (422).
        toast.error(e.response?.data?.message || t('Failed to delete account.'))
    }
}

onMounted(() => {
    loadAccountTypes()
    fetchData()
})

</script>

<style scoped>
.ledger-filter-row {
    display: grid;
    grid-template-columns: minmax(0, 1.7fr) minmax(0, 1fr) minmax(0, 1fr) minmax(0, 1.5fr) minmax(0, 1fr);
    align-items: center;
    gap: 10px;
    width: 100%;
}

.ledger-filter-row > * {
    width: 100%;
    min-width: 0;
}

.group-balance-placeholder {
    display: inline-block;
    color: #6c757d;
    font-size: 1.5rem;
    font-weight: 700;
    line-height: 1;
    vertical-align: middle;
}
</style>
