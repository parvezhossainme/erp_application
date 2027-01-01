<template>
    <v-dialog :model-value="modelValue" @update:model-value="(val) => emit('update:modelValue', val)" max-width="820">
        <v-card>
            <v-card-title>{{ $t('Automated Accounts') }}</v-card-title>
            <v-card-text>
                <p class="text-muted small mb-3">
                    {{ $t('These accounts are used by automatic debit/credit postings. A parent account cannot be selected — choose one of its child accounts. Creating the first child under an automated account moves the default to that child automatically.') }}
                </p>

                <div v-if="loading" class="text-center py-4">
                    <v-progress-circular indeterminate color="primary"></v-progress-circular>
                </div>

                <form v-else @submit.prevent="save">
                    <div v-if="errors.general" class="alert alert-danger py-2">{{ errors.general }}</div>

                    <div class="row align-items-center mb-2" v-for="setting in settings" :key="setting.key">
                        <div class="col-md-5">
                            <label :for="`automated_${setting.key}`" class="mb-0">
                                {{ $t(setting.label) }}
                                <span class="badge bg-secondary ms-1">{{ $t(setting.account_type) }}</span>
                            </label>
                        </div>
                        <div class="col-md-7">
                            <select :id="`automated_${setting.key}`" class="form-select"
                                v-model="form.accounts[setting.key]" required>
                                <option value="" disabled>{{ $t('Select account') }}</option>
                                <option v-for="account in optionsFor(setting)" :key="account.id" :value="account.id"
                                    :disabled="!account.is_selectable">
                                    {{ accountOptionText(account) }}
                                </option>
                            </select>
                            <div v-if="errors[`accounts.${setting.key}`]" class="error-msg">
                                {{ errors[`accounts.${setting.key}`] }}
                            </div>
                        </div>
                    </div>
                </form>
            </v-card-text>
            <v-card-actions>
                <v-spacer></v-spacer>
                <v-btn class="text-none" color="grey-lighten-3" rounded="0" variant="flat"
                    @click="emit('update:modelValue', false)">
                    {{ $t('common.cancel') }}
                </v-btn>
                <v-btn class="text-none text-white" color="blue-darken-4" rounded="0" variant="flat"
                    :disabled="isSubmitting || loading" :loading="isSubmitting" @click="save">
                    {{ $t('Save') }}
                </v-btn>
            </v-card-actions>
        </v-card>
    </v-dialog>
</template>
<script setup>
import axios from 'axios';
import { toast } from 'vue3-toastify';
import { accountOptionText, buildAccountHierarchy } from '@/helpers/accountOptions';
import { fetchAutomatedAccounts } from '@/helpers/automatedAccounts';
import { t } from '@/i18n';

const props = defineProps({
    modelValue: { type: Boolean, default: false },
})

const emit = defineEmits(['update:modelValue', 'saved'])

const loading = ref(false)
const isSubmitting = ref(false)
const settings = ref([])
const accounts = ref([])
const form = reactive({ accounts: {} })
const errors = reactive({})

const clearErrors = () => {
    for (const key in errors) delete errors[key]
}

const load = async () => {
    loading.value = true
    clearErrors()

    try {
        const [settingsList, response] = await Promise.all([
            fetchAutomatedAccounts(),
            axios.get('/api/ledger-accounts/options', {
                params: { approved: 1, active_status: 1, is_transaction: 1, is_closed: 0, include_groups: 1 },
            }),
        ])

        settings.value = settingsList
        accounts.value = response.data?.data ?? []
        form.accounts = Object.fromEntries(settingsList.map((setting) => [setting.key, setting.account_id ?? '']))
    } catch (e) {
        toast.error(e.response?.data?.message || t('Failed to load automated accounts.'))
    } finally {
        loading.value = false
    }
}

const optionsFor = (setting) => {
    const usedElsewhere = new Set(
        Object.entries(form.accounts)
            .filter(([key]) => key !== setting.key)
            .map(([, id]) => Number(id))
            .filter(Boolean),
    )

    return buildAccountHierarchy(accounts.value.filter((account) => (
        account.account_type_id === setting.account_type_id
        && (account.has_children || !usedElsewhere.has(account.id))
    )))
}

const save = async () => {
    isSubmitting.value = true
    clearErrors()

    try {
        const { data } = await axios.put('/api/automated-accounts', { accounts: form.accounts })

        if (data.success) {
            toast.success(data.message)
            emit('saved', data.data)
            emit('update:modelValue', false)
        }
    } catch (e) {
        if (e.response?.status === 422) {
            const respErrors = e.response.data.data ?? {}
            for (const key in respErrors) {
                errors[key] = respErrors[key].join(' ')
            }
            if (!Object.keys(respErrors).length) {
                errors.general = e.response.data.message || t('Failed to save automated accounts.')
            }
        } else {
            errors.general = e.response?.data?.message || t('Failed to save automated accounts.')
        }
    } finally {
        isSubmitting.value = false
    }
}

watch(() => props.modelValue, (open) => {
    if (open) load()
})
</script>
