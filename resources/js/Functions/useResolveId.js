import {ref} from "vue";
import { resolveEntity } from "@/Functions/resolveEntity";

export function useResolveId(id) {

    let result = ref()

    resolveEntity(id).then((data) => result.value = data)

    return result
}
