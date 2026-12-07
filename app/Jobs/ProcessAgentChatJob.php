<?php

namespace App\Jobs;

use App\Services\AgentChatService;
use App\Support\TenantContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessAgentChatJob implements ShouldQueue
{
    use InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 45;

    public function __construct(
        public readonly string $userMessageId,
        public readonly string $agentId,
        public readonly ?string $tenantId = null,
    ) {}

    public function handle(AgentChatService $chatService, TenantContext $tenantContext): void
    {
        if ($this->tenantId !== null) {
            $tenantContext->runForTenant($this->tenantId, function () use ($chatService): void {
                $chatService->processQueuedUserMessage($this->userMessageId, $this->agentId);
            });

            return;
        }

        $chatService->processQueuedUserMessage($this->userMessageId, $this->agentId);
    }
}
