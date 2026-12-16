import { Check, RefreshCw } from "lucide-react";
import { Button } from "@/components/button/button";
import { Chip } from "@/components/chip/chip";
import {
  LayerCard,
  LayerCardContent,
  LayerCardSecondary,
} from "@/components/layer-card/layer-card";
import { formatDate, formatRelative, Spec } from "./dashboard-spec";
import { useQueuedCheck } from "./use-queued-check";

type CookieHealth = {
  status: "healthy" | "unhealthy";
  message: string;
  cookie_count: number;
  session_cookie: string | null;
  session_expires_at: string | null;
  file_modified_at: string | null;
  cookie_file_fingerprint: string | null;
  probe_title: string | null;
  checked_at: string;
};

export function DashboardCookieBanner({
  cookieHealth,
}: {
  cookieHealth: CookieHealth | null;
}) {
  const {
    queue: queueHealthcheck,
    submitting: submittingCheck,
    waiting: waitingForCheck,
    busy: checkInProgress,
  } = useQueuedCheck(
    "/dashboard/cookie-health",
    "cookieHealth",
    cookieHealth?.checked_at,
  );

  const isHealthy = cookieHealth?.status === "healthy";
  const statusLabel = cookieHealth
    ? isHealthy
      ? "Active"
      : "Needs Attention"
    : "Not checked";
  const chipVariant = cookieHealth
    ? isHealthy
      ? "success"
      : "danger"
    : "default";

  return (
    <section>
      <LayerCard>
        <LayerCardSecondary className="flex flex-wrap items-center justify-between gap-3 px-3 py-2.5">
          <div className="flex items-center gap-2.5">
            <span className="text-[12.5px] font-medium text-white">
              Cookie Health
            </span>
            <Chip variant={chipVariant}>
              {isHealthy ? <Check size={10} strokeWidth={3} /> : null}
              {statusLabel}
            </Chip>
          </div>

          <Button
            type="button"
            size="xs"
            onClick={queueHealthcheck}
            disabled={checkInProgress}
            className="group shrink-0"
          >
            <RefreshCw
              size={12}
              className={
                checkInProgress
                  ? "animate-spin"
                  : "group-hover:animate-spin-once group-focus-visible:animate-spin-once"
              }
            />
            {submittingCheck
              ? "Queueing…"
              : waitingForCheck
                ? "Waiting…"
                : "Run probe"}
          </Button>
        </LayerCardSecondary>

        <LayerCardContent>
          <dl className="grid grid-cols-1 gap-x-8 gap-y-0.5 px-1 py-1 sm:grid-cols-2">
            <Spec
              label="Last checked"
              value={formatRelative(cookieHealth?.checked_at ?? null)}
              bright
            />
            <Spec
              label="Session expiry"
              value={formatDate(cookieHealth?.session_expires_at ?? null)}
            />
            <Spec
              label="Cookies found"
              value={cookieHealth?.cookie_count?.toString() ?? "—"}
            />
            <Spec
              label="Fingerprint"
              value={
                cookieHealth?.cookie_file_fingerprint
                  ? cookieHealth.cookie_file_fingerprint.slice(0, 10)
                  : "—"
              }
            />
          </dl>
        </LayerCardContent>
      </LayerCard>
    </section>
  );
}
