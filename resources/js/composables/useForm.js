import { reactive, ref } from 'vue';
import { toast } from '../toast';

/**
 * State for a create/edit form: the field values, the 422 validation errors and a "saving" flag.
 *
 *   const form = useForm({ name: '', description: '' });
 *   form.reset({ name: category.name });                       // open for editing
 *   if (await form.submit((data) => api.post('/categories', data))) { ...close the modal }
 *
 * A 422 puts the messages in form.errors (shown under each field by FormField);
 * any other error (409 conflict, 403, network) is shown as an error toast.
 */
export function useForm(defaults) {
    const fields = reactive({ ...defaults });
    const errors = ref({});
    const saving = ref(false);

    function reset(values = {}) {
        Object.assign(fields, defaults, values);
        errors.value = {};
    }

    async function submit(send) {
        saving.value = true;
        errors.value = {};
        try {
            await send({ ...fields });
            return true;
        } catch (e) {
            if (e.status === 422 && Object.keys(e.errors ?? {}).length) errors.value = e.errors;
            else toast.error(e.message);
            return false;
        } finally {
            saving.value = false;
        }
    }

    // reactive() unwraps the refs, so templates can write form.errors and form.saving.
    return reactive({ fields, errors, saving, reset, submit });
}
