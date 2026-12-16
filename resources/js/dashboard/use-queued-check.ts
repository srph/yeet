import { router } from "@inertiajs/react";
import { useEffect, useRef, useState } from "react";

/**
 * Queue a background check, then reload one prop every 2s until its
 * `checked_at` moves (or ~30s pass, so a stuck worker doesn't poll forever).
 */
export function useQueuedCheck(
  url: string,
  prop: string,
  checkedAt: string | null | undefined,
) {
  const [submitting, setSubmitting] = useState(false);
  const [waiting, setWaiting] = useState(false);
  const previous = useRef<string | null>(null);

  const queue = () => {
    previous.current = checkedAt ?? null;
    setSubmitting(true);
    router.post(
      url,
      {},
      {
        preserveScroll: true,
        onSuccess: () => setWaiting(true),
        onFinish: () => setSubmitting(false),
      },
    );
  };

  useEffect(() => {
    if (waiting && checkedAt && checkedAt !== previous.current) {
      setWaiting(false);
    }
  }, [checkedAt, waiting]);

  useEffect(() => {
    if (!waiting) return;

    let attempts = 0;
    const interval = window.setInterval(() => {
      attempts += 1;

      if (attempts > 15) {
        window.clearInterval(interval);
        setWaiting(false);
        return;
      }

      router.reload({ only: [prop] });
    }, 2000);

    return () => window.clearInterval(interval);
  }, [waiting, prop]);

  return { queue, submitting, waiting, busy: submitting || waiting };
}
