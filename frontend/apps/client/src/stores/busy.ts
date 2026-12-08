import { reactive } from 'vue'

/** App-wide "something is loading" state: route changes + in-flight API calls. */
export const busy = reactive({ route: false, api: 0 })
