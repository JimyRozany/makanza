'use client';

import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import {
  addMaintenanceComment,
  createMaintenance,
  listMaintenance,
  listRentals,
  maintenanceAction,
  uploadMaintenanceAttachment,
  type Role,
} from '@/lib/api/phase5';
import { useT } from './i18n';
import { btn, btnGhost, Card, errMsg, field, QueryState, StatusBadge } from './ui';

export function Maintenance({ role }: { role: Role }) {
  const { t } = useT();
  const qc = useQueryClient();
  const q = useQuery({ queryKey: ['maintenance', role], queryFn: () => listMaintenance(role) });
  const rentals = useQuery({
    queryKey: ['rentals', role],
    queryFn: () => listRentals(role),
    enabled: role === 'tenant',
  });
  const [rentalId, setRentalId] = useState<number>(0);
  const [category, setCategory] = useState('general');
  const [title, setTitle] = useState('');
  const [description, setDescription] = useState('');
  const [commentById, setCommentById] = useState<Record<number, string>>({});

  const create = useMutation({
    mutationFn: () => createMaintenance({ rental_id: rentalId, category, title, description }),
    onSuccess: () => {
      setTitle('');
      setDescription('');
      void qc.invalidateQueries({ queryKey: ['maintenance', role] });
    },
  });
  const comment = useMutation({
    mutationFn: ({ id, body }: { id: number; body: string }) => addMaintenanceComment(role, id, body),
    onSuccess: () => void qc.invalidateQueries({ queryKey: ['maintenance', role] }),
  });
  const action = useMutation({
    mutationFn: ({ id, kind, body }: { id: number; kind: 'start' | 'resolve' | 'reject' | 'assign'; body?: Record<string, unknown> }) =>
      maintenanceAction(role, id, kind, body),
    onSuccess: () => void qc.invalidateQueries({ queryKey: ['maintenance', role] }),
  });
  const upload = useMutation({
    mutationFn: ({ id, file }: { id: number; file: File }) => uploadMaintenanceAttachment(role, id, file),
    onSuccess: () => void qc.invalidateQueries({ queryKey: ['maintenance', role] }),
  });

  return (
    <div>
      {role === 'tenant' && (
        <Card>
          <h2 className="font-medium">{t('createMaintenance')}</h2>
          <div className="mt-3 grid gap-2 sm:grid-cols-2">
            <select className={field} value={rentalId} onChange={(event) => setRentalId(Number(event.target.value))}>
              <option value={0}>—</option>
              {rentals.data?.data.filter((rental) => rental.status === 'active').map((rental) => (
                <option key={rental.id} value={rental.id}>{rental.listing?.title ?? `Rental #${rental.id}`}</option>
              ))}
            </select>
            <input className={field} value={category} maxLength={30} onChange={(event) => setCategory(event.target.value)} placeholder={t('maintenanceCategory')} />
            <input className={field} value={title} maxLength={190} onChange={(event) => setTitle(event.target.value)} placeholder={t('maintenanceTitle')} />
            <input className={field} value={description} maxLength={5000} onChange={(event) => setDescription(event.target.value)} placeholder={t('maintenanceDescription')} />
          </div>
          <button type="button" className={`${btn} mt-3`} disabled={!rentalId || !title || !description || create.isPending} onClick={() => create.mutate()}>
            {t('createMaintenance')}
          </button>
          {create.isError && <p role="alert" className="mt-2 text-sm text-red-700">{errMsg(create.error, t('error'))}</p>}
        </Card>
      )}

      <div className="mt-4">
        <QueryState loading={q.isLoading} error={q.error} empty={!q.data?.data.length} onRetry={() => void q.refetch()}>
          <ul className="space-y-3">
            {q.data?.data.map((item) => (
              <Card key={item.id}>
                <div className="flex items-center justify-between gap-2">
                  <span className="font-medium">#{item.id} · {item.title}</span>
                  <StatusBadge status={item.status} />
                </div>
                <p className="mt-1 text-sm text-zinc-600 dark:text-zinc-400">{item.category} · {item.description}</p>
                {item.resolution_note && <p className="mt-2 text-sm">{item.resolution_note}</p>}
                {item.rejection_reason && <p className="mt-2 text-sm">{item.rejection_reason}</p>}

                <div className="mt-3 flex flex-wrap gap-2">
                  {role === 'landlord' && item.status === 'pending' && (
                    <button type="button" className={btn} onClick={() => action.mutate({ id: item.id, kind: 'start' })}>Start</button>
                  )}
                  {role === 'landlord' && item.status === 'in_progress' && (
                    <>
                      <button type="button" className={btn} onClick={() => action.mutate({ id: item.id, kind: 'resolve', body: { note: 'Resolved' } })}>Resolve</button>
                      <button type="button" className={btnGhost} onClick={() => action.mutate({ id: item.id, kind: 'reject', body: { reason: 'Rejected' } })}>Reject</button>
                    </>
                  )}
                </div>

                <div className="mt-3 flex flex-wrap gap-2">
                  <input
                    className={field}
                    value={commentById[item.id] ?? ''}
                    maxLength={2000}
                    onChange={(event) => setCommentById((current) => ({ ...current, [item.id]: event.target.value }))}
                    placeholder={t('addComment')}
                  />
                  <button type="button" className={btn} disabled={!commentById[item.id]} onClick={() => comment.mutate({ id: item.id, body: commentById[item.id] ?? '' })}>
                    {t('send')}
                  </button>
                  <label className={`${btn} cursor-pointer`}>
                    {t('uploadAttachment')}
                    <input
                      type="file"
                      accept="image/jpeg,image/png,image/webp,application/pdf"
                      className="hidden"
                      onChange={(event) => {
                        const file = event.target.files?.[0];
                        if (file) upload.mutate({ id: item.id, file });
                      }}
                    />
                  </label>
                </div>
                {(comment.isError || upload.isError || action.isError) && (
                  <p role="alert" className="mt-2 text-sm text-red-700">
                    {errMsg(comment.error ?? upload.error ?? action.error, t('error'))}
                  </p>
                )}
              </Card>
            ))}
          </ul>
        </QueryState>
      </div>
    </div>
  );
}
