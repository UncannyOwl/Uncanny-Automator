<?php

declare(strict_types=1);

namespace UncannyPageBuilder\Infrastructure\WordPress;

use UncannyPageBuilder\Application\Publishing\WorkingCanvasRefresherInterface;

/**
 * Cron worker for derived working canvas refreshes with bounded retries.
 *
 * A completed refresh can update editor CSS but cannot create an immutable
 * artifact or move a public pointer. Failures are retried with the existing
 * bounded queue policy.
 */
final class WpCronWorkingCanvasRefreshRunner
{
    private const BATCH_SIZE = 25;
    private const RECOVERY_DELAY_SECONDS = 60;

    public function __construct(
        private readonly WpCronWorkingCanvasRefreshQueue $queue,
        private readonly WorkingCanvasRefresherInterface $workingCanvas,
    ) {
    }

    public function register(): void
    {
        add_action(WpCronWorkingCanvasRefreshQueue::HOOK, [$this, 'run']);
    }

    /**
     * Keep the refresh event while another request installs the Page Builder tables.
     *
     * WordPress removes a due cron event before it calls the hook. Without a
     * callback the event is lost, and the queued pages wait until a later
     * enqueue schedules a new one. While the tables install, Page Builder does
     * not start in this request, so the queue is left as it is and the event is
     * put back for the normal recovery delay.
     */
    public static function registerWhileTablesInstall(): void
    {
        add_action(WpCronWorkingCanvasRefreshQueue::HOOK, static function (): void {
            // scheduleRecovery() contains and reports its own failure.
            self::scheduleRecovery();
        });
    }

    public function run(): void
    {
        $this->runBatch(self::BATCH_SIZE);
    }

    /**
     * @return array{processed: int, completed: int, requeued: int, terminal: int}
     */
    public function runBatch(int $limit): array
    {
        $result = [
            'processed' => 0,
            'completed' => 0,
            'requeued' => 0,
            'terminal' => 0,
        ];

        try {
            $jobs = $this->queue->claimBatch($limit);
        } catch (\Throwable $failure) {
            // WP-Cron is a public WordPress boundary. A queue backend failure
            // must not terminate the cron request or block unrelated events.
            self::reportBoundaryFailure('queue_claim', $failure);
            self::scheduleRecovery();

            return $result;
        }

        foreach ($jobs as $job) {
            $pageId = $job['page_id'];
            $attempts = $job['attempts'];
            $claimToken = $job['claim_token'];
            $result['processed']++;

            try {
                $this->workingCanvas->refresh($pageId);
                $this->queue->complete($pageId, $claimToken);
                $result['completed']++;
                continue;
            } catch (\Throwable $e) {
                try {
                    $requeued = $this->retryOrGiveUp(
                        $pageId,
                        $attempts,
                        $claimToken,
                        'working_canvas_refresh_exception',
                        'Working canvas refresh failed (' . $e::class . ').',
                    );
                } catch (\Throwable $queueFailure) {
                    // Do not report a retry or terminal result when the queue
                    // did not record either state. The claim lease expires and
                    // a recovery event can claim the job again.
                    self::reportBoundaryFailure('queue_recovery', $queueFailure, $pageId);
                    self::scheduleRecovery();
                    continue;
                }
            }

            $result[$requeued ? 'requeued' : 'terminal']++;
        }

        return $result;
    }

    private function retryOrGiveUp(
        int $pageId,
        int $attempts,
        string $claimToken,
        string $errorCode,
        string $errorMessage,
    ): bool {
        $requeued = $this->queue->releaseForRetry(
            $pageId,
            $attempts,
            $claimToken,
            $errorCode,
            $errorMessage,
        );

        if (!function_exists('error_log')) {
            return $requeued;
        }

        if ($requeued) {
            DiagnosticLog::write(sprintf(
                'Uncanny Page Builder working canvas refresh failed for page %d (attempt %d of %d, %s): %s',
                $pageId,
                $attempts + 1,
                WpCronWorkingCanvasRefreshQueue::MAX_ATTEMPTS,
                $errorCode,
                $errorMessage,
            ));

            return true;
        }

        DiagnosticLog::write(sprintf(
            'Uncanny Page Builder working canvas refresh for page %d reached the attempt cap (%d, %s) and will not retry until the page is queued again: %s',
            $pageId,
            WpCronWorkingCanvasRefreshQueue::MAX_ATTEMPTS,
            $errorCode,
            $errorMessage,
        ));

        return false;
    }

    private static function scheduleRecovery(): void
    {
        try {
            if (!function_exists('wp_next_scheduled') || !function_exists('wp_schedule_single_event')) {
                return;
            }

            $timestamp = time() + self::RECOVERY_DELAY_SECONDS;
            $scheduled = wp_next_scheduled(WpCronWorkingCanvasRefreshQueue::HOOK);
            if ($scheduled !== false && $scheduled <= $timestamp) {
                return;
            }

            if (!wp_schedule_single_event($timestamp, WpCronWorkingCanvasRefreshQueue::HOOK)) {
                throw new \RuntimeException('WordPress did not schedule the working canvas recovery event.');
            }
        } catch (\Throwable $failure) {
            self::reportBoundaryFailure('schedule_recovery', $failure);
        }
    }

    private static function reportBoundaryFailure(string $step, \Throwable $failure, int $pageId = 0): void
    {
        $pageContext = $pageId > 0 ? sprintf(' for page %d', $pageId) : '';

        DiagnosticLog::write(sprintf(
            '[Uncanny Page Builder] Working canvas cron step "%s" failed%s (%s).',
            $step,
            $pageContext,
            $failure::class,
        ));
    }
}
