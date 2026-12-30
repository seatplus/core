import {ref} from "vue";
import { useResolveEntity } from "@/Functions/useResolveEntity";

export function useResolveId(id) {

    let result = ref()

    useResolveEntity()(id).then((data) => result.value = data)

    return result
}
