const META_KEY = 'heidari:log-photo-draft:v1'
const IDB_NAME = 'heidari-client'
const IDB_VERSION = 1
const IDB_STORE = 'blobs'
const PHOTO_KEY = 'log-photo-draft'

export type LogPhotoPhase = 'name' | 'cam' | 'scan' | 'result' | 'fix'

export interface LogPhotoDraftItem {
  name: string
  unit: string
  recommended_qty: number
  seen_qty: number
  qty: number
  kcal_per_unit: number
  protein_per_unit: number
  carbs_per_unit: number
  fat_per_unit: number
  fiber_per_unit: number
  free?: boolean
}

export interface LogPhotoDraftMeta {
  phase: LogPhotoPhase
  draft: string
  mealSlotId: number | null
  mealName: string
  day: string
  remainingBefore: number
  realName: string
  note: string
  logId: number | null
  detectedTitle: string
  seenKcal: number
  items: LogPhotoDraftItem[]
  fixed: boolean
  isSimulated: boolean
  pastDayAcked: boolean
  fileName?: string
  fileType?: string
  savedAt: number
}

function openDb(): Promise<IDBDatabase | null> {
  if (typeof indexedDB === 'undefined') return Promise.resolve(null)
  return new Promise((resolve) => {
    try {
      const req = indexedDB.open(IDB_NAME, IDB_VERSION)
      req.onerror = () => resolve(null)
      req.onupgradeneeded = () => {
        const db = req.result
        if (!db.objectStoreNames.contains(IDB_STORE)) {
          db.createObjectStore(IDB_STORE)
        }
      }
      req.onsuccess = () => resolve(req.result)
    } catch {
      resolve(null)
    }
  })
}

async function idbPut(key: string, value: Blob): Promise<boolean> {
  const db = await openDb()
  if (!db) return false
  return new Promise((resolve) => {
    try {
      const tx = db.transaction(IDB_STORE, 'readwrite')
      tx.objectStore(IDB_STORE).put(value, key)
      tx.oncomplete = () => {
        db.close()
        resolve(true)
      }
      tx.onerror = () => {
        db.close()
        resolve(false)
      }
    } catch {
      db.close()
      resolve(false)
    }
  })
}

async function idbGet(key: string): Promise<Blob | null> {
  const db = await openDb()
  if (!db) return null
  return new Promise((resolve) => {
    try {
      const tx = db.transaction(IDB_STORE, 'readonly')
      const req = tx.objectStore(IDB_STORE).get(key)
      req.onsuccess = () => {
        db.close()
        resolve((req.result as Blob | undefined) || null)
      }
      req.onerror = () => {
        db.close()
        resolve(null)
      }
    } catch {
      db.close()
      resolve(null)
    }
  })
}

async function idbDelete(key: string): Promise<void> {
  const db = await openDb()
  if (!db) return
  return new Promise((resolve) => {
    try {
      const tx = db.transaction(IDB_STORE, 'readwrite')
      tx.objectStore(IDB_STORE).delete(key)
      tx.oncomplete = () => {
        db.close()
        resolve()
      }
      tx.onerror = () => {
        db.close()
        resolve()
      }
    } catch {
      db.close()
      resolve()
    }
  })
}

export function readLogPhotoDraftMeta(): LogPhotoDraftMeta | null {
  if (typeof sessionStorage === 'undefined') return null
  try {
    const raw = sessionStorage.getItem(META_KEY)
    if (!raw) return null
    const parsed = JSON.parse(raw) as LogPhotoDraftMeta
    if (!parsed || typeof parsed !== 'object') return null
    return parsed
  } catch {
    return null
  }
}

export function writeLogPhotoDraftMeta(meta: LogPhotoDraftMeta): void {
  if (typeof sessionStorage === 'undefined') return
  try {
    sessionStorage.setItem(META_KEY, JSON.stringify({ ...meta, savedAt: Date.now() }))
  } catch {
    // Quota / private mode
  }
}

export async function saveLogPhotoDraft(
  meta: Omit<LogPhotoDraftMeta, 'savedAt'>,
  file: File | Blob | null
): Promise<void> {
  const payload: LogPhotoDraftMeta = {
    ...meta,
    fileName: file instanceof File ? file.name : meta.fileName,
    fileType: file?.type || meta.fileType,
    savedAt: Date.now(),
  }
  writeLogPhotoDraftMeta(payload)
  if (file) {
    await idbPut(PHOTO_KEY, file)
  }
}

export async function loadLogPhotoDraft(): Promise<{ meta: LogPhotoDraftMeta; file: File | null } | null> {
  const meta = readLogPhotoDraftMeta()
  if (!meta) return null
  const blob = await idbGet(PHOTO_KEY)
  let file: File | null = null
  if (blob) {
    const name = meta.fileName || 'food-draft.jpg'
    const type = meta.fileType || blob.type || 'image/jpeg'
    file = new File([blob], name, { type, lastModified: meta.savedAt || Date.now() })
  }
  return { meta, file }
}

export async function clearLogPhotoDraft(): Promise<void> {
  if (typeof sessionStorage !== 'undefined') {
    try {
      sessionStorage.removeItem(META_KEY)
    } catch {}
  }
  await idbDelete(PHOTO_KEY)
}

export function isLogPhotoDraftDirty(meta: Pick<LogPhotoDraftMeta, 'phase' | 'draft'> & { hasFile?: boolean }): boolean {
  if (meta.hasFile) return true
  if (meta.phase !== 'name') return true
  return Boolean(meta.draft.trim())
}
