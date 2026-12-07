<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, router } from '@inertiajs/vue3';
import { ref, computed } from 'vue';

const props = defineProps({
    users: Array,
});

const search = ref('');
const filterTab = ref('all'); // 'all' | 'orphaned' | 'super_admin' | 'owner' | 'mechanic' | 'customer'

const orphanedCount = computed(() => props.users.filter(u => u.is_orphaned).length);

const filteredUsers = computed(() => {
    return props.users.filter(u => {
        if (filterTab.value === 'orphaned' && !u.is_orphaned) return false;
        if (['super_admin', 'owner', 'mechanic', 'customer'].includes(filterTab.value) && u.role !== filterTab.value) return false;

        if (search.value) {
            const q = search.value.toLowerCase();
            const matchName = (u.name || '').toLowerCase().includes(q);
            const matchEmail = (u.email || '').toLowerCase().includes(q);
            const matchPhone = (u.phone || '').toLowerCase().includes(q);
            const matchGarage = (u.garage_name || '').toLowerCase().includes(q);
            if (!matchName && !matchEmail && !matchPhone && !matchGarage) return false;
        }
        return true;
    });
});

const deleteUser = (user) => {
    if (confirm(`Delete user '${user.name}' (${user.email})? This cannot be undone.`)) {
        router.delete(route('admin.users.destroy', user.id), {
            preserveScroll: true,
        });
    }
};

const cleanupOrphaned = () => {
    if (confirm(`Delete all ${orphanedCount.value} orphaned user account(s)? This cannot be undone.`)) {
        router.post(route('admin.users.cleanup-orphaned'), {}, {
            preserveScroll: true,
        });
    }
};

const roleBadgeClass = (role) => {
    switch (role) {
        case 'super_admin': return 'bg-purple-100 text-purple-800';
        case 'owner': return 'bg-indigo-100 text-indigo-800';
        case 'mechanic': return 'bg-amber-100 text-amber-800';
        case 'manager': return 'bg-blue-100 text-blue-800';
        default: return 'bg-gray-100 text-gray-800';
    }
};
</script>

<template>
    <Head title="Users & Orphaned Accounts" />

    <AuthenticatedLayout>
        <div class="px-2 sm:px-0 space-y-6">
            <!-- Header -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900 tracking-tight">Platform Users</h1>
                    <p class="mt-1 text-sm text-gray-500">View all accounts across workshops and clean up orphaned users.</p>
                </div>
                <button
                    v-if="orphanedCount > 0"
                    type="button"
                    @click="cleanupOrphaned"
                    class="inline-flex items-center justify-center gap-2 rounded-lg bg-rose-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-rose-500 transition-colors"
                >
                    Clean Up Orphaned ({{ orphanedCount }})
                </button>
            </div>

            <!-- Stats & Filters -->
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 space-y-4">
                <div class="flex flex-col md:flex-row md:items-center justify-between gap-3">
                    <div class="flex flex-wrap gap-1.5">
                        <button
                            v-for="tab in [
                                { key: 'all', label: `All (${users.length})` },
                                { key: 'orphaned', label: `Orphaned (${orphanedCount})` },
                                { key: 'owner', label: 'Owners' },
                                { key: 'mechanic', label: 'Mechanics' },
                                { key: 'customer', label: 'Customers' },
                                { key: 'super_admin', label: 'Super Admin' },
                            ]"
                            :key="tab.key"
                            type="button"
                            @click="filterTab = tab.key"
                            :class="[
                                'px-3 py-1.5 rounded-lg text-xs font-semibold transition-colors',
                                filterTab === tab.key
                                    ? 'bg-primary-600 text-white shadow-sm'
                                    : 'bg-gray-100 text-gray-700 hover:bg-gray-200'
                            ]"
                        >
                            {{ tab.label }}
                        </button>
                    </div>

                    <div class="w-full md:w-72">
                        <input
                            v-model="search"
                            type="text"
                            placeholder="Search name, email, phone, garage..."
                            class="block w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500"
                        />
                    </div>
                </div>
            </div>

            <!-- Users Table -->
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="py-3.5 pl-4 pr-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider sm:pl-6">User</th>
                                <th class="px-3 py-3.5 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Role</th>
                                <th class="px-3 py-3.5 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Garage / Status</th>
                                <th class="relative py-3.5 pl-3 pr-4 sm:pr-6 text-right text-xs font-semibold text-gray-600 uppercase tracking-wider">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 bg-white">
                            <tr v-for="u in filteredUsers" :key="u.id" class="hover:bg-gray-50">
                                <td class="py-3.5 pl-4 pr-3 text-sm sm:pl-6">
                                    <div class="font-semibold text-gray-900">{{ u.name }}</div>
                                    <div class="text-xs text-gray-500">{{ u.email }}</div>
                                    <div v-if="u.phone" class="text-xs text-gray-400">{{ u.phone }}</div>
                                </td>
                                <td class="whitespace-nowrap px-3 py-3.5 text-xs">
                                    <span :class="['inline-flex items-center px-2.5 py-0.5 rounded-full font-semibold capitalize', roleBadgeClass(u.role)]">
                                        {{ u.role.replace('_', ' ') }}
                                    </span>
                                </td>
                                <td class="whitespace-nowrap px-3 py-3.5 text-xs">
                                    <span v-if="u.is_trashed" class="inline-flex items-center px-2.5 py-0.5 rounded-full font-semibold bg-rose-100 text-rose-800">
                                        Soft-Deleted (Blocks Email)
                                    </span>
                                    <span v-else-if="u.is_orphaned" class="inline-flex items-center px-2.5 py-0.5 rounded-full font-semibold bg-rose-100 text-rose-800">
                                        Orphaned (No Garage/Profile)
                                    </span>
                                    <span v-else-if="u.garage_name" class="text-gray-700 font-medium">
                                        {{ u.garage_name }}
                                    </span>
                                    <span v-else class="text-gray-400">Platform-wide</span>
                                </td>
                                <td class="whitespace-nowrap py-3.5 pl-3 pr-4 text-right text-sm font-medium sm:pr-6">
                                    <button
                                        v-if="u.role !== 'super_admin'"
                                        type="button"
                                        @click="deleteUser(u)"
                                        class="text-rose-600 hover:text-rose-900 font-semibold text-xs"
                                    >
                                        Delete
                                    </button>
                                    <span v-else class="text-xs text-gray-400">Protected</span>
                                </td>
                            </tr>
                            <tr v-if="filteredUsers.length === 0">
                                <td colspan="4" class="px-6 py-8 text-center text-sm text-gray-500">
                                    No users match the selected filter.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
