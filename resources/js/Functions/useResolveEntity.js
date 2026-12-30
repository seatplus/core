import { useHttp } from "@inertiajs/vue3";
import { getEntityFromId } from "@/actions/Seatplus/Web/Http/Controllers/Shared/HelperController";

export function useResolveEntity() {
    const http = useHttp({});

    // ESI may be down for a while, so a failed lookup is expected: null tells the caller to show the id.
    return async (id) => {
        try {
            return await http.get(getEntityFromId.url(id));
        } catch {
            return null;
        }
    };
}
