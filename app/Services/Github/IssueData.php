<?php

namespace App\Services\Github;

use App\Enums\IssueStatus;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;

/**
 * The validated part of a GitHub issue that DevSync uses. API responses and
 * webhook payloads describe issues in the same format, so both go through here.
 */
final readonly class IssueData
{
    private function __construct(
        public int $githubId,
        public int $number,
        public string $title,
        public IssueStatus $status,
        public ?string $author,
        public CarbonImmutable $createdAt,
        public CarbonImmutable $updatedAt,
        public ?CarbonImmutable $closedAt,
    ) {}

    /**
     * @throws GithubException when a field is missing or has the wrong type
     */
    public static function fromGithub(mixed $issue): self
    {
        $validator = Validator::make(is_array($issue) ? $issue : [], [
            'id' => ['required', 'integer', 'min:1'],
            'number' => ['required', 'integer', 'min:1'],
            'title' => ['required', 'string', 'max:512'],
            'state' => ['required', 'string', 'in:open,closed'],
            'state_reason' => ['nullable', 'string', 'max:50'],
            // Null when the author's account was deleted.
            'user' => ['nullable', 'array'],
            'user.login' => ['nullable', 'string', 'max:255'],
            'created_at' => ['required', 'date'],
            'updated_at' => ['required', 'date'],
            'closed_at' => ['nullable', 'date'],
        ]);

        if ($validator->fails()) {
            throw new GithubException(GithubError::Malformed);
        }

        return new self(
            githubId: (int) $issue['id'],
            number: (int) $issue['number'],
            title: $issue['title'],
            status: IssueStatus::fromGithub($issue['state'], $issue['state_reason'] ?? null),
            author: $issue['user']['login'] ?? null,
            createdAt: CarbonImmutable::parse($issue['created_at'])->utc(),
            updatedAt: CarbonImmutable::parse($issue['updated_at'])->utc(),
            closedAt: isset($issue['closed_at']) ? CarbonImmutable::parse($issue['closed_at'])->utc() : null,
        );
    }

    /**
     * The only fields kept from a webhook payload while it waits in the queue.
     *
     * @return array<string, mixed>
     */
    public static function onlyNeededFields(array $issue): array
    {
        return [
            ...array_intersect_key($issue, array_flip([
                'id', 'number', 'title', 'state', 'state_reason', 'created_at', 'updated_at', 'closed_at',
            ])),
            'user' => ['login' => $issue['user']['login'] ?? null],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toAttributes(): array
    {
        return [
            'number' => $this->number,
            'title' => $this->title,
            'status' => $this->status,
            'author' => $this->author,
            'github_created_at' => $this->createdAt,
            'github_updated_at' => $this->updatedAt,
            'closed_at' => $this->closedAt,
        ];
    }
}
