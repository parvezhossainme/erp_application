<template>
    <v-app id="inspire">
        <!-- sidebar -->
        <SideBar></SideBar>
        <!-- Route loading bar -->
        <div class="route-progress" :class="{ 'is-loading': routeLoading }"></div>
        <!-- Page Content -->
        <v-main color="green">
            <div class="page-stage">
                <router-view v-slot="{ Component, route }">
                    <transition name="page-fade" mode="out-in">
                        <div :key="route.path" class="page-view">
                            <component :is="Component" />
                        </div>
                    </transition>
                </router-view>
            </div>
        </v-main>

        <!-- Footer -->
        <v-footer padless app inset style="padding: 0!important;">
            <div class="px-4 py-2 bg-gray text-center w-100">

                {{ new Date().getFullYear() }} — <strong> {{ $t('common.developedBy') }} Rashedul</strong>

            </div>
        </v-footer>

    </v-app>
</template>

<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import SideBar from './includes/SideBar.vue'

const router = useRouter()
const routeLoading = ref(false)
let showTimer = null
let hideTimer = null
let removeBefore = null
let removeAfter = null

const startLoading = () => {
    clearTimeout(showTimer)
    clearTimeout(hideTimer)
    showTimer = setTimeout(() => {
        routeLoading.value = true
    }, 120)
}

const finishLoading = () => {
    clearTimeout(showTimer)
    clearTimeout(hideTimer)
    hideTimer = setTimeout(() => {
        routeLoading.value = false
    }, 180)
}

onMounted(() => {
    removeBefore = router.beforeEach((to, from, next) => {
        if (to.path !== from.path) startLoading()
        next()
    })
    removeAfter = router.afterEach(() => finishLoading())
})

onBeforeUnmount(() => {
    removeBefore?.()
    removeAfter?.()
    clearTimeout(showTimer)
    clearTimeout(hideTimer)
})
</script>

<style scoped>
.route-progress {
    position: fixed;
    top: 0;
    left: 0;
    z-index: 3000;
    width: 0;
    height: 3px;
    border-radius: 0 3px 3px 0;
    background: linear-gradient(90deg, #1d4ed8, #60a5fa);
    opacity: 0;
    pointer-events: none;
    transition: width 0.3s ease, opacity 0.2s ease;
}

.route-progress.is-loading {
    width: 85%;
    opacity: 1;
    transition: width 0.8s cubic-bezier(0.2, 0.7, 0.3, 1), opacity 0.1s ease;
}

.page-stage {
    position: relative;
    min-height: 60vh;
}

.page-view {
    width: 100%;
}

.page-fade-enter-active {
    transition: opacity 0.12s ease;
}

.page-fade-leave-active {
    transition: opacity 0.06s ease;
}

.page-fade-enter-from,
.page-fade-leave-to {
    opacity: 0;
}

@media (prefers-reduced-motion: reduce) {
    .route-progress,
    .route-progress.is-loading,
    .page-fade-enter-active,
    .page-fade-leave-active {
        transition: none;
    }
}
</style>
