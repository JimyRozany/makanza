import { beforeEach, describe, expect, it, vi } from 'vitest';
import { listMessages, markConversationRead, sendMessage, startConversation } from '@/lib/api/messaging';

const ok = (data: unknown) =>
  vi.fn().mockResolvedValue({ ok: true, status: 200, json: async () => data, headers: new Headers() });

describe('messaging api', () => {
  beforeEach(() => vi.restoreAllMocks());

  it('starts a conversation with listing_id and body', async () => {
    global.fetch = ok({ data: { id: 5 } });
    await startConversation(9, 'Hello');
    const [url, init] = (global.fetch as ReturnType<typeof vi.fn>).mock.calls[0];
    expect(url).toBe('http://localhost:8000/api/v1/conversations');
    expect(init.method).toBe('POST');
    expect(JSON.parse(init.body)).toEqual({ listing_id: 9, body: 'Hello' });
  });

  it('sends a message to the conversation endpoint', async () => {
    global.fetch = ok({ data: { id: 1 } });
    await sendMessage(5, 'Hi');
    const [url, init] = (global.fetch as ReturnType<typeof vi.fn>).mock.calls[0];
    expect(url).toBe('http://localhost:8000/api/v1/conversations/5/messages');
    expect(JSON.parse(init.body)).toEqual({ body: 'Hi' });
  });

  it('passes the cursor (encoded) when paging older messages', async () => {
    global.fetch = ok({ data: [], meta: { per_page: 30, next_cursor: null, prev_cursor: null } });
    await listMessages(5, 'a b+c');
    expect((global.fetch as ReturnType<typeof vi.fn>).mock.calls[0][0]).toBe(
      'http://localhost:8000/api/v1/conversations/5/messages?cursor=a%20b%2Bc',
    );
    await listMessages(5);
    expect((global.fetch as ReturnType<typeof vi.fn>).mock.calls[1][0]).toBe(
      'http://localhost:8000/api/v1/conversations/5/messages',
    );
  });

  it('marks read with an empty body by default and message_id when given', async () => {
    global.fetch = ok({ data: { conversation_id: 5, last_read_message_id: 3 } });
    await markConversationRead(5);
    await markConversationRead(5, 3);
    const calls = (global.fetch as ReturnType<typeof vi.fn>).mock.calls;
    expect(JSON.parse(calls[0][1].body)).toEqual({});
    expect(JSON.parse(calls[1][1].body)).toEqual({ message_id: 3 });
  });
});
