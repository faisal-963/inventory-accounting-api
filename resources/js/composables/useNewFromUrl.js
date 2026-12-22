import { watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';

/**
 * Opens a page's "new" form when the address says ?new=1 (quick finder), then removes it from the
 * address so that a refresh or the back button does not open the form again.
 */
export function useNewFromUrl(allowed, openForm) {
    const route = useRoute();
    const router = useRouter();

    watch(
        () => route.query.new,
        (value) => {
            if (!value) return;
            if (allowed) openForm();
            const { new: _, ...query } = route.query;
            router.replace({ query });
        },
        { immediate: true },
    );
}
