import { getJson } from "@/Functions/http";
import { getEntityFromId } from "@/actions/Seatplus/Web/Http/Controllers/Shared/HelperController";

// ESI may be down for a while, so a failed lookup is expected: null tells the caller to show the id.
export async function resolveEntity(id) {
    try {
        return await getJson(getEntityFromId.url(id));
    } catch {
        return null;
    }
}
