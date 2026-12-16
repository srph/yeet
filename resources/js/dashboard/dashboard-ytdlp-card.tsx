import { Dialog } from "@base-ui/react/dialog";
import { Check, Copy, Download, RefreshCw } from "lucide-react";
import { useEffect, useState } from "react";
import { Button } from "@/components/button/button";
import { Chip } from "@/components/chip/chip";
import {
  LayerCard,
  LayerCardContent,
  LayerCardSecondary,
} from "@/components/layer-card/layer-card";
import { useNow } from "@/hooks/use-now";
import { formatDate, formatRelative, Spec } from "./dashboard-spec";
import { useQueuedCheck } from "./use-queued-check";

export type YtDlpVersions = {
  current: string | null;
  latest: string | null;
  latest_url: string | null;
  latest_released_at: string | null;
  latest_error: string | null;
  outdated: boolean;
  checked_at: string | null;
  binary: string;
  hostname: string;
  app_path: string;
};

/** What gets pasted into an agent with shell access to the server. */
function updatePrompt(v: YtDlpVersions) {
  return `yt-dlp on the Yeet production server is out of date: ${v.current} is installed and ${v.latest} is the latest release${v.latest_url ? ` (${v.latest_url})` : ""}. An old yt-dlp can't solve YouTube's JS challenge, so YouTube downloads fail with "No downloadable stream is available".

Update it and confirm YouTube works:

1. SSH into the server (hostname \`${v.hostname}\`) as forge.
2. Run \`sudo ${v.binary} -U\`. The binary is root-owned, so this needs sudo — ask me for the password rather than guessing. If it says yt-dlp was installed another way (pip, brew), update it that way instead.
3. Check \`${v.binary} --version\` prints ${v.latest}.
4. In ${v.app_path}, run \`php artisan ytdlp:versions\` so the dashboard shows the new version, then \`php artisan ytdlp:check --probe\` and confirm the probe reports \`ok: yes\`.

No queue worker restart is needed — each download job runs the binary fresh.`;
}

/** The daily check runs at 04:00; two missed runs means the scheduler is down. */
const STALE_AFTER_MS = 48 * 60 * 60 * 1000;

export function DashboardYtDlpCard({ ytdlp }: { ytdlp: YtDlpVersions | null }) {
  const check = useQueuedCheck("/dashboard/ytdlp", "ytdlp", ytdlp?.checked_at);
  const now = useNow(60_000);
  const known = ytdlp?.current != null && ytdlp.latest != null;
  const stale =
    ytdlp?.checked_at != null &&
    now - new Date(ytdlp.checked_at).getTime() > STALE_AFTER_MS;
  const [label, variant] = !ytdlp
    ? (["Not checked", "default"] as const)
    : ytdlp.outdated
      ? (["Update available", "danger"] as const)
      : !known
        ? (["Unknown", "default"] as const)
        : stale
          ? (["Stale", "default"] as const)
          : (["Up to date", "success"] as const);

  return (
    <section>
      <LayerCard>
        <LayerCardSecondary className="flex flex-wrap items-center justify-between gap-3 px-3 py-2.5">
          <div className="flex items-center gap-2.5">
            <span className="text-[12.5px] font-medium text-white">yt-dlp</span>
            <Chip variant={variant}>
              {variant === "success" ? (
                <Check size={10} strokeWidth={3} />
              ) : null}
              {label}
            </Chip>
          </div>

          <div className="flex items-center gap-2">
            <Button
              type="button"
              size="xs"
              variant={ytdlp?.outdated ? "outline" : undefined}
              onClick={check.queue}
              disabled={check.busy}
              className="group shrink-0"
            >
              <RefreshCw
                size={12}
                className={
                  check.busy
                    ? "animate-spin"
                    : "group-hover:animate-spin-once group-focus-visible:animate-spin-once"
                }
              />
              {check.submitting
                ? "Queueing…"
                : check.waiting
                  ? "Waiting…"
                  : "Check now"}
            </Button>
            {ytdlp?.outdated ? <UpdateDialog ytdlp={ytdlp} /> : null}
          </div>
        </LayerCardSecondary>

        <LayerCardContent>
          <dl className="grid grid-cols-1 gap-x-8 gap-y-0.5 px-1 py-1 sm:grid-cols-2">
            <Spec
              label="Last checked"
              value={formatRelative(ytdlp?.checked_at ?? null)}
              bright
            />
            <Spec label="Installed" value={ytdlp?.current ?? "—"} />
            <Spec label="Latest" value={ytdlp?.latest ?? "—"} />
            <Spec
              label="Released"
              value={formatDate(ytdlp?.latest_released_at ?? null)}
            />
            <Spec label="Host" value={ytdlp?.hostname ?? "—"} />
          </dl>
        </LayerCardContent>
      </LayerCard>
    </section>
  );
}

function UpdateDialog({ ytdlp }: { ytdlp: YtDlpVersions }) {
  const prompt = updatePrompt(ytdlp);
  const [copied, setCopied] = useState(false);

  useEffect(() => {
    if (!copied) return;
    const timeout = window.setTimeout(() => setCopied(false), 2000);
    return () => window.clearTimeout(timeout);
  }, [copied]);

  const copy = async () => {
    try {
      await navigator.clipboard.writeText(prompt);
      setCopied(true);
    } catch {
      // Clipboard can be blocked (insecure origin, denied permission). The
      // prompt is selectable text, so a manual copy still works.
    }
  };

  return (
    <Dialog.Root>
      <Dialog.Trigger
        render={
          <Button type="button" size="xs" className="shrink-0">
            <Download size={12} />
            Update
          </Button>
        }
      />
      <Dialog.Portal>
        <Dialog.Backdrop className="fixed inset-0 z-40 bg-black/60 transition-opacity duration-150 data-starting-style:opacity-0 data-ending-style:opacity-0" />
        <Dialog.Popup className="fixed top-1/2 left-1/2 z-50 w-[calc(100vw-2rem)] max-w-xl -translate-1/2 rounded-lg border border-neutral-800 bg-neutral-900 font-sans text-neutral-50 tracking-[-0.011em] antialiased outline-none transition duration-150 ease-swoop data-starting-style:scale-95 data-starting-style:opacity-0 data-ending-style:scale-95 data-ending-style:opacity-0">
          <div className="px-4 pt-4 pb-3">
            <Dialog.Title className="text-[15px] font-semibold tracking-[-0.02em] text-white">
              Update yt-dlp
            </Dialog.Title>
            <Dialog.Description className="mt-1 text-[13px] text-neutral-400">
              <span className="font-mono">{ytdlp.current}</span> →{" "}
              <span className="font-mono">{ytdlp.latest}</span>. Paste this into
              an agent that can SSH into the server.
            </Dialog.Description>
          </div>

          <pre className="mx-1 max-h-80 overflow-y-auto rounded-lg bg-neutral-800 p-3 font-mono text-[12px] leading-relaxed whitespace-pre-wrap text-neutral-200">
            {prompt}
          </pre>

          <div className="flex justify-end gap-2 p-3">
            <Dialog.Close
              render={
                <Button type="button" variant="outline">
                  Close
                </Button>
              }
            />
            <Button type="button" onClick={copy}>
              {copied ? <Check size={14} /> : <Copy size={14} />}
              {copied ? "Copied" : "Copy prompt"}
            </Button>
          </div>
        </Dialog.Popup>
      </Dialog.Portal>
    </Dialog.Root>
  );
}
