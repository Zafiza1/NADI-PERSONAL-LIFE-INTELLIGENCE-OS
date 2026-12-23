import { create } from 'zustand'

/** Shared by the side panel and the AI Companion page, so a conversation continues across both. */
export const useChat = create<{ id: string | null; draft: string; open: (id: string | null) => void; ask: (draft: string) => void }>((set) => ({
  id: null, draft: '', open: (id) => set({ id }), ask: (draft) => set({ draft }),
}))

