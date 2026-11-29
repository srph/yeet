import { useRef, useState } from "react";
import { motion, AnimatePresence, MotionConfig } from "motion/react";
import { Head, router } from "@inertiajs/react";
import { useYeetMutation } from "../mutations";
import { useDownloadMeta } from "../queries";
import type { DownloadMeta } from "../types";
import invariant from "tiny-invariant";
import { cn } from "@/lib/utils";
import { SiteFooter } from "@/components/site-footer/site-footer";
import { HomeDefault } from "./home-default";
import { HomeDownloadActions } from "./home-download-actions";
import { HomeDownloadTracking } from "./home-download-tracking";
import { useHomeMotion } from "./home-motion";

/**
 * Moves between the form and a download's tracking screen by rewriting the
 * URL and the `download` prop with a client-side visit — no request, so it is
 * as instant as the local state it replaced. Back from /d/{id} lands on /.
 */
const showDownload = (download: DownloadMeta | null, replace = false) => {
  const visit = {
    url: download ? `/d/${download.id}` : "/",
    props: (props: Record<string, unknown>) => ({ ...props, download }),
    // Same key, so Home stays mounted and the fade-through still runs.
    preserveState: true,
  };

  if (replace) {
    router.replace(visit);
  } else {
    router.push(visit);
  }
};

/**
 * Rendered by both / and /d/{id}; the URL is the source of truth for which
 * download is open. `download` is the row /d/{id} hands over on a cold load,
 * null after "Start over", and absent on /.
 */
// @TODO: Improve failed downloads
export default function Home({ download }: { download?: DownloadMeta | null }) {
  const [url, setUrl] = useState("");

  const [format, setFormat] = useState<"mp3" | "mp4">("mp4");

  const { homeExit, trackingExit, dock } = useHomeMotion();

  const {
    mutateAsync: yeet,
    error: yeetError,
    isPending: isYeetPending,
    isError: isYeetError,
    reset: resetYeet,
  } = useYeetMutation();

  // Read off the page prop rather than the mutation: a mutation clears its
  // data the moment it starts again, so a retry would drop the tracking screen
  // and flash the form until the new row came back.
  const { data: downloadMeta, refetch: refetchDownloadMeta } = useDownloadMeta(
    download?.id,
    download ?? undefined,
  );

  // The inline players stream from download_url, which is presigned for an
  // hour and minted per serialization. A tab left open past that fails its
  // next range request; refetching the row mints a fresh link.
  //
  // Keyed on the URL that failed so a genuinely dead object (pruned, S3 down)
  // costs one retry rather than a request loop: the refetch returns the same
  // link, the player errors again, and this URL's turn is already spent.
  const spentSourceUrl = useRef<string | null>(null);

  const handleSourceError = () => {
    const failed = downloadMeta?.download_url;
    if (!failed || spentSourceUrl.current === failed) return;

    spentSourceUrl.current = failed;
    void refetchDownloadMeta();
  };

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!url.trim()) return;
    try {
      showDownload(await yeet({ url, format }));
    } catch {
      // Surfaced via yeetErrorMessage
    }
  };

  // Re-submits the row's own source rather than the form's: a /d/{id} opened
  // from a shared link has an empty form. Dedupe means this joins a live row
  // if someone already re-yeeted it. Replace, not push — the dead row's link
  // isn't somewhere Back should lead.
  const handleRetry = async () => {
    invariant(downloadMeta, "Download Metadata is required");
    try {
      showDownload(
        await yeet({
          url: downloadMeta.source_url,
          format: downloadMeta.format,
        }),
        true,
      );
    } catch {
      // Surfaced via download tracking / yeetErrorMessage
    }
  };

  const handleDownload = () => {
    const a = document.createElement("a");
    invariant(downloadMeta, "Download Metadata is required");
    invariant(downloadMeta.download_url, "Download URL is required");
    invariant(downloadMeta.storage_file_name, "Download file name is required");
    a.href = downloadMeta.download_url;
    a.download = downloadMeta.storage_file_name;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
  };

  const handleDownloadAnother = () => {
    resetYeet();
    setUrl("");
    showDownload(null);
  };

  const isTracking = Boolean(downloadMeta);

  // Follows the live row, so a download opened before its probe lands picks
  // up its name once yt-dlp reports it. "Untitled" is the placeholder POST
  // stores until then (and yt-dlp's own fallback for a post with no title) —
  // not a name worth putting in the tab. Mirrored in app.blade.php for the
  // cold load.
  const pageTitle =
    downloadMeta && downloadMeta.source_title !== "Untitled"
      ? downloadMeta.source_title
      : "Video Downloader";

  return (
    // Every other page in this app opts back into scrolling the same way:
    // app.css sets body { overflow-hidden } globally, so a page's own root has
    // to be the scrollport. Home was the only one that never did, which is why
    // a tall spec sheet had nowhere to go and grew up under the logo instead.
    //
    // layoutScroll because this is the scrollport, not the window: without it
    // the tracking screen's layout animation reads a scrolled offset as the
    // element having moved, and glides it back across the scroll distance.
    <MotionConfig reducedMotion="user">
      <motion.div
        layoutScroll
        className="fixed inset-0 overflow-y-auto tracking-tight text-white"
      >
        <Head title={pageTitle} />

        {/* The logo floats over that scroll, so on mobile tracking it needs a
            ground of its own — without one the plate slides up behind bare
            text on its way past. */}
        <div
          className={cn(
            "fixed inset-x-0 top-0 z-10 flex items-center justify-center gap-2.5 px-4 py-5",
            isTracking &&
              "bg-linear-to-b from-neutral-950 from-60% to-transparent pb-8 min-[880px]:bg-none min-[880px]:pb-5",
          )}
        >
          <img
            src="/logo.svg"
            alt=""
            width="444"
            height="457"
            className="h-7 w-auto"
          />
          <span className="font-sans text-xl font-semibold text-white">
            Yeet
          </span>
        </div>

        <div
          className={cn(
            "grid min-h-full justify-items-center px-4",
            isTracking
              ? // Top-aligned against a fixed pad on mobile rather than centred:
                // the plate then lands in the same place whatever the spec sheet
                // does underneath it. pb-44 is the docked CTA's full height —
                // 56px of scrim over two 44px buttons and their bottom pad — so
                // the last spec row can still be scrolled clear of the fade.
                // Desktop keeps the same 1fr/auto split as the form: the footer
                // is still in flow, so the plate centres in the space above it.
                "items-start pt-24 pb-44 min-[880px]:grid-rows-[1fr_auto] min-[880px]:items-center min-[880px]:pt-20 min-[880px]:pb-5"
              : // 1fr over auto: the form centres in the space the footer leaves,
                // and the footer sits against the bottom of a short page without
                // being pinned there.
                "grid-rows-[1fr_auto] items-center pt-20 pb-5",
          )}
        >
          {/* Each screen staggers its own entrance (see home-motion.ts); the
              wrappers here only own the exit, which moves as one block.
              popLayout pulls the leaving screen out of flow in place, so the
              grid can switch layouts under it without it jumping. */}
          <MotionConfig
            transition={{ duration: 0.4, type: "spring", bounce: 0 }}
          >
            <AnimatePresence initial={false} mode="popLayout">
              {downloadMeta ? (
                <motion.div key="queued" exit={trackingExit}>
                  <HomeDownloadTracking
                    meta={downloadMeta}
                    onRetry={handleRetry}
                    onDownload={handleDownload}
                    onDownloadAnother={handleDownloadAnother}
                    onSourceError={handleSourceError}
                  />
                </motion.div>
              ) : (
                <motion.div
                  key="form"
                  exit={homeExit}
                  className="w-full max-w-120 min-w-0"
                >
                  <HomeDefault
                    url={url}
                    format={format}
                    isYeetPending={isYeetPending}
                    yeetErrorMessage={isYeetError ? yeetError.message : null}
                    onUrlChange={setUrl}
                    onFormatChange={setFormat}
                    onSubmit={handleSubmit}
                  />
                </motion.div>
              )}
            </AnimatePresence>
          </MotionConfig>

          {/* Tracking on a phone still drops the footer: the dock owns the
              bottom of the viewport. Desktop has no dock, so the footer stays. */}
          <SiteFooter
            className={cn("mt-8", isTracking && "hidden min-[880px]:flex")}
          />
        </div>

        {/* ── the docked CTA ── */}
        {/* Rendered here rather than inside the rail so it is nowhere near the
            transform the tracking screen animates in on: a transformed ancestor
            would become the containing block and this would stop being fixed to
            the viewport. The scrim is what lets the spec sheet run underneath —
            it fades into the page ground instead of colliding with the button.
            pointer-events stay off everywhere but the buttons themselves, so the
            fade band doesn't swallow taps on the rows showing through it. */}
        <AnimatePresence>
          {downloadMeta ? (
            <motion.div
              key="dock"
              {...dock}
              className="pointer-events-none fixed inset-x-0 bottom-0 z-10 bg-linear-to-t from-neutral-950 from-55% to-transparent px-4 pt-14 pb-[max(1.25rem,env(safe-area-inset-bottom))] min-[880px]:hidden"
            >
              <div className="pointer-events-auto mx-auto w-[min(1000px,100vw_-_2rem)]">
                <HomeDownloadActions
                  status={downloadMeta.status}
                  onRetry={handleRetry}
                  onDownload={handleDownload}
                  onDownloadAnother={handleDownloadAnother}
                />
              </div>
            </motion.div>
          ) : null}
        </AnimatePresence>
      </motion.div>
    </MotionConfig>
  );
}
