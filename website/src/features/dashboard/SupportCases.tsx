'use client';

import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import {
  addSupportMessage,
  createSupportCase,
  listRentals,
  listSupportCases,
  reopenSupportCase,
  type Role,
} from '@/lib/api/phase5';
import { useT } from './i18n';
import { btn, Card, errMsg, field, QueryState, StatusBadge } from './ui';

export function SupportCases({ role }: { role: Role }) {
  const { t } = useT();
  const qc = useQueryClient();
  const q = useQuery({ queryKey: ['support-cases'], queryFn: listSupportCases });
  const rentals = useQuery({ queryKey: ['rentals', role], queryFn: () => listRentals(role) });
  const [type, setType] = useState<'ticket' | 'complaint' | 'dispute'>('ticket');
  const [rentalId, setRentalId] = useState(0);
  const [subject, setSubject] = useState('');
  const [description, setDescription] = useState('');
  const [messageById, setMessageById] = useState<Record<number, string>>({});

  const create = useMutation({
    mutationFn: () => createSupportCase({
      type,
      rental_id: type === 'dispute' && rentalId ? rentalId : undefined,
      subject,
      description,
    }),
    onSuccess: () => {
      setSubject('');
      setDescription('');
      void qc.invalidateQueries({ queryKey: ['support-cases'] });
    },
  });
  const message = useMutation({
    mutationFn: ({ id, body }: { id: number; body: string }) => addSupportMessage(id, body),
    onSuccess: () => void qc.invalidateQueries({ queryKey: ['support-cases'] }),
  });
  const reopen = useMutation({
    mutationFn: (id: number) => reopenSupportCase(id),
    onSuccess: () => void qc.invalidateQueries({ queryKey: ['support-cases'] }),
  });

  return (
    <div>
      <Card>
        <h2 className="font-medium">{t('createSupport')}</h2>
        <div className="mt-3 grid gap-2 sm:grid-cols-2">
          <select className={field} value={type} onChange={(event) => setType(event.target.value as typeof type)}>
            <option value="ticket">Ticket</option>
            <option value="complaint">Complaint</option>
            <option value="dispute">Dispute</option>
          </select>
          {type === 'dispute' && (
            <select className={field} value={rentalId} onChange={(event) => setRentalId(Number(event.target.value))}>
              <option value={0}>— Rental —</option>
              {rentals.data?.data.map((rental) => (
                <option key={rental.id} value={rental.id}>{rental.listing?.title ?? `Rental #${rental.id}`}</option>
              ))}
            </select>
          )}
          <input className={field} value={subject} maxLength={190} onChange={(event) => setSubject(event.target.value)} placeholder={t('supportSubject')} />
          <input className={field} value={description} maxLength={5000} onChange={(event) => setDescription(event.target.value)} placeholder={t('supportDescription')} />
        </div>
        <button type="button" className={`${btn} mt-3`} disabled={!subject || !description || (type === 'dispute' && !rentalId) || create.isPending} onClick={() => create.mutate()}>
          {t('createSupport')}
        </button>
        {create.isError && <p role="alert" className="mt-2 text-sm text-red-700">{errMsg(create.error, t('error'))}</p>}
      </Card>

      <div className="mt-4">
        <QueryState loading={q.isLoading} error={q.error} empty={!q.data?.data.length} onRetry={() => void q.refetch()}>
          <ul className="space-y-3">
            {q.data?.data.map((item) => (
              <Card key={item.id}>
                <div className="flex items-center justify-between gap-2">
                  <span className="font-medium">#{item.reference} · {item.subject}</span>
                  <StatusBadge status={item.status} />
                </div>
                <p className="mt-1 text-sm text-zinc-600 dark:text-zinc-400">{item.type} · {item.description}</p>
                {item.resolution_note && <p className="mt-2 text-sm">{item.resolution_note}</p>}
                {item.status === 'resolved' && (
                  <button type="button" className={`${btn} mt-3`} onClick={() => reopen.mutate(item.id)}>{t('reopenSupport')}</button>
                )}
                <div className="mt-3 flex flex-wrap gap-2">
                  <input
                    className={field}
                    value={messageById[item.id] ?? ''}
                    maxLength={2000}
                    onChange={(event) => setMessageById((current) => ({ ...current, [item.id]: event.target.value }))}
                    placeholder={t('typeMessage')}
                  />
                  <button type="button" className={btn} disabled={!messageById[item.id]} onClick={() => message.mutate({ id: item.id, body: messageById[item.id] ?? '' })}>
                    {t('send')}
                  </button>
                </div>
                {(message.isError || reopen.isError) && (
                  <p role="alert" className="mt-2 text-sm text-red-700">{errMsg(message.error ?? reopen.error, t('error'))}</p>
                )}
              </Card>
            ))}
          </ul>
        </QueryState>
      </div>
    </div>
  );
}
