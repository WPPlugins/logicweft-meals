import { createContext, useCallback, useContext, useEffect, useState, type ReactNode } from 'react';

export type NoticeTone = 'success' | 'warn' | 'danger' | 'info';

interface Notice {
  id: number;
  text: string;
  tone: NoticeTone;
}

const NoticeContext = createContext<(text: string, tone?: NoticeTone) => void>(() => undefined);

export const useNotice = () => useContext(NoticeContext);

/** A short message at the bottom of the screen, read out by screen readers. */
export function NoticeProvider({ children }: { children: ReactNode }) {
  const [notices, setNotices] = useState<Notice[]>([]);
  const notify = useCallback((text: string, tone: NoticeTone = 'success') => {
    setNotices((list) => [...list.slice(-2), { id: Date.now() + Math.random(), text, tone }]);
  }, []);
  useEffect(() => {
    if (notices.length === 0) return;
    const timer = setTimeout(() => setNotices((list) => list.slice(1)), 4000);
    return () => clearTimeout(timer);
  }, [notices]);
  return (
    <NoticeContext.Provider value={notify}>
      {children}
      <div className="lwmeals-op-notices" role="status" aria-live="polite">
        {notices.map((notice) => (
          <div key={notice.id} className="lwmeals-op-notice" data-tone={notice.tone}>
            {notice.text}
          </div>
        ))}
      </div>
    </NoticeContext.Provider>
  );
}
