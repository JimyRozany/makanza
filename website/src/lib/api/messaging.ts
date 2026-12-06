import type { ApiPaginatedResponse, ApiSuccessResponse } from '@/types/api';
import { apiClient } from './client';

/** Phase 6.1 contract: API_SPECIFICATION.md §7 (shared authenticated endpoints, participants only). */
export interface MessageItem {
  id: number;
  conversation_id: number;
  sender_id: number;
  is_mine: boolean;
  body: string;
  created_at: string;
}
export interface ConversationItem {
  id: number;
  listing: { id: number; title: string; slug: string } | null;
  counterpart: { id: number; name: string } | null;
  last_message: MessageItem | null;
  last_message_at: string | null;
  unread_count: number;
  created_at: string;
}
export interface MessagePage {
  data: MessageItem[];
  meta: { per_page: number; next_cursor: string | null; prev_cursor: string | null };
}

export const MESSAGE_MAX_LENGTH = 2000;

export const listConversations = () => apiClient<ApiPaginatedResponse<ConversationItem>>('/conversations');

export const listMessages = (conversationId: number, cursor?: string | null) =>
  apiClient<MessagePage>(
    `/conversations/${conversationId}/messages${cursor ? `?cursor=${encodeURIComponent(cursor)}` : ''}`,
  );

export const sendMessage = (conversationId: number, body: string) =>
  apiClient<ApiSuccessResponse<MessageItem>>(`/conversations/${conversationId}/messages`, {
    method: 'POST',
    body: JSON.stringify({ body }),
  });

/** Students only (the API returns 403 for owners). Reuses the (listing, student) conversation. */
export const startConversation = (listingId: number, body: string) =>
  apiClient<ApiSuccessResponse<ConversationItem>>('/conversations', {
    method: 'POST',
    body: JSON.stringify({ listing_id: listingId, body }),
  });

export const markConversationRead = (conversationId: number, messageId?: number) =>
  apiClient<ApiSuccessResponse<{ conversation_id: number; last_read_message_id: number | null }>>(
    `/conversations/${conversationId}/read`,
    { method: 'POST', body: JSON.stringify(messageId ? { message_id: messageId } : {}) },
  );
