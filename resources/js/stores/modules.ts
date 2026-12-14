import { defineStore } from 'pinia'
import { ref } from 'vue'
import { api } from '../api'
import type { RouteLocationRaw } from 'vue-router'
import type { ModuleSchema, ModuleSummary } from '../types'

export const useModulesStore = defineStore('modules', () => {
    const modules = ref<ModuleSummary[]>([])
    const schemas = ref<Record<string, ModuleSchema>>({})

    async function loadModules(): Promise<void> {
        modules.value = await api.modules()
    }

    async function schema(name: string): Promise<ModuleSchema> {
        schemas.value[name] ??= await api.module(name)

        return schemas.value[name]
    }

    /** Where a module opens: its listing, or the form of its single item. */
    function moduleLocation(module: ModuleSummary): RouteLocationRaw {
        if (!module.singleton) {
            return { name: 'module.index', params: { module: module.name } }
        }

        return module.singletonId ? { name: 'module.edit', params: { module: module.name, id: module.singletonId } } : { name: 'module.create', params: { module: module.name } }
    }

    return { modules, loadModules, schema, moduleLocation }
})
