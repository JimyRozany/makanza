<?php

namespace App\Services;

use App\Enums\RentalStatus;
use App\Exceptions\ApiException;
use App\Models\AbuseReport;
use App\Models\Rental;
use App\Models\Review;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class ReviewService
{
    public function __construct(private AuditLogger $audit) {}

    /** @param array{rental_id:int,reviewable_type:string,reviewable_id:int,rating:int,comment?:?string} $data */
    public function create(User $author, array $data): Review
    {
        return DB::transaction(function () use ($author, $data): Review {
            $rental = Rental::query()->lockForUpdate()->findOrFail($data['rental_id']);

            if (! in_array($rental->status, [RentalStatus::Active, RentalStatus::Ended], true)) {
                throw new ApiException('review_not_allowed', 'Reviews require an active or ended rental.', 403);
            }

            $linkedToAuthor = $rental->student_id === $author->id || $rental->owner_id === $author->id;
            if (! $linkedToAuthor) {
                throw new ApiException('review_not_allowed', 'The caller is not linked to this rental.', 403);
            }

            $validSubject = match ($author->id === $rental->student_id ? 'student' : 'owner') {
                'student' => match ($data['reviewable_type']) {
                    'property' => $rental->property_id === $data['reviewable_id'],
                    'user' => $rental->owner_id === $data['reviewable_id'],
                    default => false,
                },
                'owner' => $data['reviewable_type'] === 'user'
                    && $rental->student_id === $data['reviewable_id'],
            };

            if (! $validSubject) {
                throw new ApiException('review_not_allowed', 'The review subject is not linked to this rental.', 403);
            }

            try {
                $review = Review::query()->create([
                    'author_id' => $author->id,
                    'rental_id' => $rental->id,
                    'reviewable_type' => $data['reviewable_type'],
                    'reviewable_id' => $data['reviewable_id'],
                    'rating' => $data['rating'],
                    'comment' => $data['comment'] ?? null,
                    'status' => 'published',
                ]);
            } catch (QueryException $exception) {
                if ((string) $exception->getCode() === '23000') {
                    throw new ApiException('duplicate_review', 'A review for this rental and subject already exists.', 409);
                }

                throw $exception;
            }

            $this->audit->recordCreated('review.created', $review, $author);

            return $review->load(['author', 'rental']);
        });
    }

    /** @param array{rating?:int,comment?:?string} $data */
    public function update(Review $review, User $author, array $data): Review
    {
        if ($review->author_id !== $author->id) {
            abort(404);
        }
        if ($review->status !== 'published') {
            throw new ApiException('invalid_transition', 'Only published reviews can be edited.', 422);
        }

        $old = $review->attributesToArray();
        $review->update($data);
        $this->audit->recordUpdated('review.updated', $review, $old, $author);

        return $review->refresh()->load(['author', 'rental']);
    }

    public function deleteOwn(Review $review, User $author): void
    {
        if ($review->author_id !== $author->id) {
            abort(404);
        }

        $old = $review->attributesToArray();
        $review->delete();
        $this->audit->record('review.deleted', $review, $old, ['deleted' => true], $author);
    }

    public function hide(Review $review, User $moderator, string $reason): Review
    {
        if ($review->trashed() || $review->status === 'hidden') {
            throw new ApiException('invalid_transition', 'Only published reviews can be hidden.', 422);
        }

        $old = $review->attributesToArray();
        $review->forceFill(['status' => 'hidden'])->save();
        $this->audit->recordUpdated('review.hidden', $review, $old, $moderator);
        $this->audit->record('review.hide_reason', $review, null, ['reason' => $reason], $moderator);

        return $review->refresh()->load(['author', 'rental']);
    }

    public function restore(Review $review, User $moderator): Review
    {
        if ($review->trashed() || $review->status !== 'hidden') {
            throw new ApiException('invalid_transition', 'Only hidden reviews can be restored.', 422);
        }

        $old = $review->attributesToArray();
        $review->forceFill(['status' => 'published'])->save();
        $this->audit->recordUpdated('review.restored', $review, $old, $moderator);

        return $review->refresh()->load(['author', 'rental']);
    }

    public function deleteAsModerator(Review $review, User $moderator): void
    {
        if ($review->trashed()) {
            throw new ApiException('invalid_transition', 'The review is already deleted.', 422);
        }

        $old = $review->attributesToArray();
        $review->delete();
        $this->audit->record('review.deleted_by_moderator', $review, $old, ['deleted' => true], $moderator);
    }
}
