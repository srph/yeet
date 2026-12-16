const dateTime = new Intl.DateTimeFormat(undefined, {
  dateStyle: "medium",
  timeStyle: "short",
});

export function formatDate(value: string | null) {
  return value ? dateTime.format(new Date(value)) : "—";
}

export function formatRelative(value: string | null) {
  if (!value) return "—";

  const seconds = Math.round((Date.now() - new Date(value).getTime()) / 1000);
  if (seconds < 60) return `${Math.max(0, seconds)}s ago`;
  if (seconds < 3600) return `${Math.floor(seconds / 60)}m ago`;
  if (seconds < 86400) return `${Math.floor(seconds / 3600)}h ago`;
  return formatDate(value);
}

/** One label · · · value row in a dashboard card's spec sheet. */
export function Spec({
  label,
  value,
  bright,
}: {
  label: string;
  value: string;
  bright?: boolean;
}) {
  return (
    <div className="flex items-baseline gap-2.5 py-1 text-[12.5px]">
      <dt className="font-mono whitespace-nowrap uppercase tracking-wide text-neutral-500">
        {label}
      </dt>
      <span className="h-px flex-1 self-center bg-[repeating-linear-gradient(90deg,var(--color-neutral-700)_0_2px,transparent_2px_5px)]" />
      <dd
        className={`whitespace-nowrap font-mono uppercase tracking-wide tabular-nums ${bright ? "text-white" : "text-neutral-300"}`}
      >
        {value}
      </dd>
    </div>
  );
}
