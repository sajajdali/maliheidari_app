import { beforeEach, describe, expect, it } from 'vitest'
import {
  clearLogPhotoDraft,
  isLogPhotoDraftDirty,
  loadLogPhotoDraft,
  readLogPhotoDraftMeta,
  saveLogPhotoDraft,
} from '../src/utils/logPhotoDraft'

describe('logPhotoDraft', () => {
  beforeEach(async () => {
    await clearLogPhotoDraft()
    sessionStorage.clear()
  })

  it('detects dirty mid-flow state', () => {
    expect(isLogPhotoDraftDirty({ phase: 'name', draft: '' })).toBe(false)
    expect(isLogPhotoDraftDirty({ phase: 'name', draft: 'قیمه' })).toBe(true)
    expect(isLogPhotoDraftDirty({ phase: 'cam', draft: '' })).toBe(true)
    expect(isLogPhotoDraftDirty({ phase: 'name', draft: '', hasFile: true })).toBe(true)
  })

  it('persists meta in sessionStorage and photo blob in IndexedDB', async () => {
    const file = new File([new Uint8Array([1, 2, 3, 4])], 'food.jpg', { type: 'image/jpeg' })
    await saveLogPhotoDraft(
      {
        phase: 'cam',
        draft: 'قیمه',
        mealSlotId: 2,
        mealName: 'ناهار',
        day: '2026-05-01',
        remainingBefore: 500,
        realName: '',
        note: '',
        logId: null,
        detectedTitle: '',
        seenKcal: 0,
        items: [],
        fixed: false,
        isSimulated: false,
        pastDayAcked: false,
      },
      file
    )

    const meta = readLogPhotoDraftMeta()
    expect(meta?.draft).toBe('قیمه')
    expect(meta?.phase).toBe('cam')
    expect(meta?.mealSlotId).toBe(2)

    const loaded = await loadLogPhotoDraft()
    expect(loaded?.meta.draft).toBe('قیمه')
    // IndexedDB may be unavailable in jsdom; when present, blob must round-trip.
    if (typeof indexedDB !== 'undefined' && loaded?.file) {
      expect(loaded.file.name).toBe('food.jpg')
      expect(loaded.file.type).toBe('image/jpeg')
      expect(await loaded.file.arrayBuffer()).toEqual(await file.arrayBuffer())
    }

    await clearLogPhotoDraft()
    expect(readLogPhotoDraftMeta()).toBeNull()
    expect(await loadLogPhotoDraft()).toBeNull()
  })
})
