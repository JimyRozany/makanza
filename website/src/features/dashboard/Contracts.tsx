'use client';

import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useRef } from 'react';
import { downloadContract, listContracts, uploadContract, type ContractItem, type Role } from '@/lib/api/phase5';
import { useT } from './i18n';
import { btn, btnGhost, errMsg, StatusBadge } from './ui';

export function Contracts({ role, rentalId }: { role: Role; rentalId: number }) {
  const { t } = useT();
  const qc = useQueryClient();
  const input = useRef<HTMLInputElement>(null);
  const q = useQuery({ queryKey: ['contracts', role, rentalId], queryFn: () => listContracts(role, rentalId) });
  const up = useMutation({
    mutationFn: (f: File) => uploadContract(role, rentalId, f),
    onSuccess: () => { if (input.current) input.current.value = ''; void qc.invalidateQueries({ queryKey: ['contracts', role, rentalId] }); },
  });
  const dl = useMutation({ mutationFn: (c: ContractItem) => downloadContract(role, c) });
  const items = (q.data?.data ?? []) as ContractItem[];
  return (
    <div className="mt-3 border-t border-zinc-200 pt-2 dark:border-zinc-800">
      <p className="text-sm font-medium">{t('contracts')}</p>
      {q.isLoading && <p className="text-xs text-zinc-500">{t('loading')}</p>}
      <ul className="mt-1 space-y-1">
        {items.map((c) => (
          <li key={c.id} className="flex flex-wrap items-center gap-2 text-sm">
            <span>v{c.version} · {c.original_name}</span><StatusBadge status={c.status} />
            <button className={btnGhost} disabled={dl.isPending} onClick={() => dl.mutate(c)}>{t('download')}</button>
          </li>
        ))}
      </ul>
      <div className="mt-2 flex items-center gap-2">
        <input ref={input} type="file" accept="application/pdf,image/jpeg,image/png" aria-label={t('fileHint')} className="text-xs" />
        <button className={btn} disabled={up.isPending} onClick={() => { const f = input.current?.files?.[0]; if (f) up.mutate(f); }}>{t('upload')}</button>
      </div>
      {(up.isError || dl.isError) && <p role="alert" className="mt-1 text-sm text-red-700">{errMsg(up.error ?? dl.error, t('error'))}</p>}
    </div>
  );
}
