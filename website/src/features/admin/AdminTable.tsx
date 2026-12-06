'use client';

import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState, type ReactNode } from 'react';
import { adminAction, adminDelete, adminList } from '@/lib/api/phase5';
import { btn, btnGhost, Card, errMsg, field, QueryState, StatusBadge } from '@/features/dashboard/ui';
import { useT } from '@/features/dashboard/i18n';

export interface RowAction<T> {
  label: string;
  path: string;
  /** Show only for these statuses. */
  when: (row: T) => boolean;
  /** Extra input: the body key and whether it is required. */
  input?: { key: string; required?: boolean; placeholder: string };
  /** Fixed body fields. */
  body?: (row: T) => Record<string, unknown>;
  danger?: boolean;
  method?: 'POST' | 'DELETE';
}

function ActionButton<T extends { id: number }>({ resource, row, a }: { resource: string; row: T; a: RowAction<T> }) {
  const { t } = useT();
  const qc = useQueryClient();
  const [open, setOpen] = useState(false);
  const [text, setText] = useState('');
  const m = useMutation({
    mutationFn: () => a.method === 'DELETE'
      ? adminDelete(resource, row.id)
      : adminAction(resource, row.id, a.path, { ...(a.body?.(row) ?? {}), ...(a.input && text ? { [a.input.key]: text } : {}) }),
    onSuccess: () => { setOpen(false); setText(''); void qc.invalidateQueries({ queryKey: ['admin', resource] }); },
  });
  const run = () => (a.input && !open ? setOpen(true) : m.mutate());
  return (
    <span className="inline-flex flex-wrap items-center gap-1">
      {open && a.input && (
        <input autoFocus aria-label={a.input.placeholder} placeholder={a.input.placeholder} required={a.input.required}
          className={`${field} w-48`} value={text} onChange={(e) => setText(e.target.value)} maxLength={500} />
      )}
      <button className={a.danger ? btnGhost : btn} disabled={m.isPending || (open && !!a.input?.required && !text)} onClick={run}>{a.label}</button>
      {open && <button className="text-xs underline" onClick={() => setOpen(false)}>{t('cancel')}</button>}
      {m.isError && <span role="alert" className="w-full text-sm text-red-700">{errMsg(m.error, t('error'))}</span>}
    </span>
  );
}

export function AdminTable<T extends { id: number; status: string }>({ resource, title, summary, actions }: {
  resource: string;
  title: (row: T) => ReactNode;
  summary: (row: T) => ReactNode;
  actions: RowAction<T>[];
}) {
  const q = useQuery({ queryKey: ['admin', resource], queryFn: () => adminList<T>(resource) });
  return (
    <QueryState loading={q.isLoading} error={q.error} empty={!q.data?.data.length} onRetry={() => void q.refetch()}>
      <ul className="space-y-3">
        {q.data?.data.map((row) => (
          <Card key={row.id}>
            <div className="flex flex-wrap items-center justify-between gap-2">
              <span className="font-medium">#{row.id} · {title(row)}</span><StatusBadge status={row.status} />
            </div>
            <p className="text-sm text-zinc-600 dark:text-zinc-400">{summary(row)}</p>
            <div className="mt-2 flex flex-wrap gap-2">
              {actions.filter((a) => a.when(row)).map((a) => <ActionButton key={a.path} resource={resource} row={row} a={a} />)}
            </div>
          </Card>
        ))}
      </ul>
    </QueryState>
  );
}
