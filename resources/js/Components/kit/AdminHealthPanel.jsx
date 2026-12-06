// Copy of @okjt/dashboard 0.22 AdminHealthPanel (OKJT#91). When GenAlpha moves to @okjt/dashboard ^0.22,
// import it from there and delete this file (DECISIONS 86).
import { useCallback, useEffect, useRef, useState } from 'react';
import { Activity, AlertTriangle, Check, RefreshCw, X } from 'lucide-react';
import { Button } from '@okjt/ui';
import { AdminCard } from '@okjt/dashboard';

/*
 * System health, lifted from Naoa's Test Lab ("API Status Monitor") and made
 * general. It reads the report okjt/laravel-kit's Health::run() makes (and
 * Naoa's /test/health answered): { status, checks: { name: { label?, group?,
 * status: ok|warning|error, message, ms? } }, counts?, timestamp }.
 *
 * Two ways to feed it:
 *   - load: an async function returning the report (or the kit's
 *     { success, data } envelope). It runs on mount and on "Run again".
 *     useHealthCheck(load) gives the same state to build your own page.
 *   - report + onRun (+ running): the page already has the report, as an
 *     Inertia page does from its props.
 */
export const HEALTH_COLORS = {
  ok: { bg: 'bg-green-50', border: 'border-green-200', text: 'text-green-700', dot: 'bg-green-500' },
  warning: { bg: 'bg-amber-50', border: 'border-amber-200', text: 'text-amber-700', dot: 'bg-amber-500' },
  error: { bg: 'bg-red-50', border: 'border-red-200', text: 'text-red-700', dot: 'bg-red-500' },
  loading: { bg: 'bg-tone-50', border: 'border-tone-200', text: 'text-tone-600', dot: 'bg-tone-400' },
};
const ICONS = { ok: Check, warning: AlertTriangle, error: X, loading: RefreshCw };

const SUMMARY = {
  healthy: { label: 'All systems working', classes: 'bg-green-100 text-green-800' },
  degraded: { label: 'Something needs a look', classes: 'bg-amber-100 text-amber-800' },
  down: { label: 'Down', classes: 'bg-red-100 text-red-800' },
};

const unwrap = (res) => (res && res.checks ? res : res?.data?.checks ? res.data : res?.data?.data?.checks ? res.data.data : null);

/** Runs a health check: { report, loading, error, run }. */
export function useHealthCheck(load, { auto = true } = {}) {
  const [report, setReport] = useState(null);
  const [loading, setLoading] = useState(!!(load && auto));
  const [error, setError] = useState(null);
  const loadRef = useRef(load);
  loadRef.current = load;

  const run = useCallback(async () => {
    if (!loadRef.current) return null;
    setLoading(true);
    setError(null);
    try {
      const next = unwrap(await loadRef.current());
      if (!next) throw new Error('No health data came back');
      setReport(next);
      return next;
    } catch (e) {
      setError(e?.response?.data?.message || e?.message || 'The health check did not answer');
      return null;
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    if (auto && loadRef.current) run();
  }, [auto, run]);

  return { report, loading, error, run };
}

/** One check's status as a small badge: ok, warning, error or loading. */
export function HealthStatusBadge({ status, label }) {
  const colors = HEALTH_COLORS[status] || HEALTH_COLORS.loading;
  const Icon = ICONS[status] || RefreshCw;
  return (
    <span className={`inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border ${colors.bg} ${colors.border}`}>
      <Icon aria-hidden="true" className={`w-3.5 h-3.5 ${colors.text} ${status === 'loading' ? 'animate-spin' : ''}`} />
      <span className={`text-xs font-medium ${colors.text}`}>{label ?? status}</span>
    </span>
  );
}

function groupChecks(checks) {
  const groups = [];
  Object.entries(checks || {}).forEach(([name, check]) => {
    const key = check.group || '';
    let group = groups.find((g) => g.key === key);
    if (!group) groups.push((group = { key, items: [] }));
    group.items.push({ name, ...check });
  });
  return groups;
}

const STATUS_WORD = { ok: 'OK', warning: 'Needs a look', error: 'Not working' };

export default function AdminHealthPanel({
  load,
  report: given,
  onRun,
  running = false,
  title = 'System health',
  description,
  countsTitle = 'Counts',
  labels = {},
  showTimings = false,
  className = '',
}) {
  const own = useHealthCheck(given === undefined ? load : null);
  const report = given !== undefined ? given : own.report;
  const loading = given !== undefined ? running : own.loading;
  const error = given !== undefined ? null : own.error;
  const rerun = given !== undefined ? onRun : own.run;
  const summary = report ? { ...SUMMARY[report.status], label: labels[report.status] ?? SUMMARY[report.status]?.label ?? report.status } : null;
  const groups = groupChecks(report?.checks);
  const counts = report?.counts && Object.keys(report.counts).length ? report.counts : null;

  return (
    <AdminCard className={className}>
      <div className="flex flex-wrap items-center justify-between gap-3 mb-5">
        <div className="flex items-center gap-3 min-w-0">
          <div className="p-2 bg-accent/10 rounded-lg shrink-0">
            <Activity aria-hidden="true" className="w-5 h-5 text-accent" />
          </div>
          <div className="min-w-0">
            <h2 className="text-lg font-medium text-tone-800">{title}</h2>
            {description && <p className="text-sm text-tone-600">{description}</p>}
          </div>
        </div>
        {rerun && (
          <Button icon={RefreshCw} onClick={() => rerun()} loading={loading} disabled={loading}>
            {loading ? 'Checking…' : 'Run again'}
          </Button>
        )}
      </div>

      <div role="status" aria-live="polite">
        {report ? (
          <div className="flex flex-wrap items-center gap-3 mb-4">
            <span className={`px-3 py-1 rounded-full text-sm font-semibold ${summary?.classes || 'bg-tone-100 text-tone-700'}`}>{summary?.label}</span>
            {report.timestamp && (
              <span className="text-xs text-tone-600">Last checked {new Date(report.timestamp).toLocaleTimeString()}</span>
            )}
          </div>
        ) : loading ? (
          <p className="flex items-center gap-2 text-tone-600">
            <RefreshCw aria-hidden="true" className="w-4 h-4 animate-spin" /> Checking…
          </p>
        ) : (
          <p className="flex items-center gap-2 text-tone-700">
            <AlertTriangle aria-hidden="true" className="w-4 h-4 text-amber-700" />
            {error ? `The health check did not answer: ${error}` : 'No health report yet.'}
          </p>
        )}
      </div>

      {groups.map((group) => (
        <section key={group.key || 'checks'} className="mt-4 first:mt-0" aria-label={group.key || title}>
          {group.key && <h3 className="text-xs font-semibold uppercase tracking-wide text-tone-600 mb-2">{group.key}</h3>}
          <ul className="grid grid-cols-1 @md:grid-cols-2 @3xl:grid-cols-3 gap-3 list-none p-0 m-0">
            {group.items.map((check) => {
              const colors = HEALTH_COLORS[check.status] || HEALTH_COLORS.loading;
              return (
                <li key={check.name} data-health-check={check.name} data-status={check.status}
                  className={`p-3 rounded-xl border ${colors.bg} ${colors.border}`}>
                  <div className="flex items-center justify-between gap-2 mb-1">
                    <span className="flex items-center gap-2 min-w-0">
                      <span aria-hidden="true" className={`w-2 h-2 rounded-full shrink-0 ${colors.dot}`} />
                      <span className="text-sm font-semibold text-tone-800 truncate">{check.label || check.name}</span>
                    </span>
                    <span className={`text-xs font-medium ${colors.text}`}>{STATUS_WORD[check.status] || check.status}</span>
                  </div>
                  <p className={`text-sm ${colors.text} break-words`}>{check.message}</p>
                  {showTimings && Number.isFinite(check.ms) && <p className="text-xs text-tone-600 mt-1">{check.ms} ms</p>}
                </li>
              );
            })}
          </ul>
        </section>
      ))}

      {counts && (
        <div className="mt-5 p-4 bg-tone-50 rounded-xl">
          <h3 className="text-xs font-semibold uppercase tracking-wide text-tone-600 mb-3">{countsTitle}</h3>
          <dl className="grid grid-cols-2 @2xl:grid-cols-4 gap-4 m-0">
            {Object.entries(counts).map(([label, value]) => (
              <div key={label} className="text-center flex flex-col-reverse">
                <dt className="text-xs text-tone-600">{label.replace(/_/g, ' ')}</dt>
                <dd className="text-2xl font-bold text-accent m-0">{value ?? '?'}</dd>
              </div>
            ))}
          </dl>
        </div>
      )}
    </AdminCard>
  );
}
