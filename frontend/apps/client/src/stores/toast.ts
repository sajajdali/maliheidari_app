import { defineStore } from 'pinia'
import { ref } from 'vue'
import type { ToastItem } from '@heidari/ui'

let seq = 1

export const useToastStore = defineStore('toast', () => {
  const items = ref<ToastItem[]>([])

  function push(message: string, tone: ToastItem['tone'] = 'info', duration = 3800) {
    // same message already showing → don't stack it; keep at most 3 on screen
    if (items.value.some((t) => t.message === message)) return
    const id = seq++
    items.value = [...items.value.slice(-2), { id, tone, message }]
    if (duration > 0) {
      window.setTimeout(() => dismiss(id), duration)
    }
  }

  function dismiss(id: number) {
    items.value = items.value.filter((t) => t.id !== id)
  }

  return {
    items,
    push,
    dismiss,
    ok: (m: string) => push(m, 'ok'),
    error: (m: string) => push(m, 'error', 5000),
    warn: (m: string) => push(m, 'warn', 4500),
    info: (m: string) => push(m, 'info'),
  }
})

export const useClientToastStore = useToastStore
