<?php

declare(strict_types=1);

use App\Actions\CatchUpJetstream;
use App\Models\AccountFilter;
use App\Models\Author;
use App\Models\Hashtag;
use App\Models\Post;
use App\Models\Setting;
use App\Services\Jetstream\CatchUpResult;
use App\Services\Jetstream\JetstreamConnection;
use Illuminate\Support\Facades\Date;
use Tests\Fakes\FakeJetstreamConnection;

const NOW_US = 1_797_700_000_000_000;

function fakeStream(array $events, bool $failAfterEvents = false): FakeJetstreamConnection
{
    $fake = new FakeJetstreamConnection($events, $failAfterEvents);
    app()->instance(JetstreamConnection::class, $fake);

    return $fake;
}

function catchUp(): ?CatchUpResult
{
    return resolve(CatchUpJetstream::class)->handle();
}

beforeEach(function (): void {
    Date::setTestNow(Date::createFromTimestampMs(intdiv(NOW_US, 1000)));
    Hashtag::factory()->create(['tag' => 'laravel']);
});

it('starts at now on the first run without replaying anything', function (): void {
    $stream = fakeStream([jetstreamPost(['laravel'], timeUs: NOW_US - 1_000_000)]);

    $result = catchUp();

    expect($result->initialised)->toBeTrue()
        ->and($stream->requestedCursors)->toBe([])
        ->and(Setting::get(Setting::JetstreamCursor))->toBe(NOW_US)
        ->and(Post::query()->count())->toBe(0);
});

it('replays from the saved cursor and stops once it reaches the start of the run', function (): void {
    Setting::put(Setting::JetstreamCursor, NOW_US - 10_000_000);
    $stream = fakeStream([
        jetstreamPost(['laravel'], timeUs: NOW_US - 9_000_000),
        jetstreamPost(['rust'], timeUs: NOW_US - 5_000_000),
        jetstreamPost(['laravel'], timeUs: NOW_US),
        jetstreamPost(['laravel'], timeUs: NOW_US + 1_000_000),
    ]);

    $result = catchUp();

    expect($stream->requestedCursors)->toBe([NOW_US - 10_000_000])
        ->and($stream->closed)->toBeTrue()
        ->and($result->caughtUp)->toBeTrue()
        ->and($result->processed)->toBe(3)
        ->and($result->stored)->toBe(2)
        ->and(Setting::get(Setting::JetstreamCursor))->toBe(NOW_US)
        ->and(Setting::get(Setting::JetstreamLastRun)['stored'])->toBe(2);
});

it('stops at the event cap and keeps the cursor for the next run', function (): void {
    config(['services.jetstream.max_events' => 2]);
    Setting::put(Setting::JetstreamCursor, NOW_US - 10_000_000);
    fakeStream([
        jetstreamPost(['laravel'], timeUs: NOW_US - 9_000_000),
        jetstreamPost(['laravel'], timeUs: NOW_US - 8_000_000),
        jetstreamPost(['laravel'], timeUs: NOW_US - 7_000_000),
    ]);

    $result = catchUp();

    expect($result->caughtUp)->toBeFalse()
        ->and($result->lagSeconds)->toBe(8)
        ->and(Setting::get(Setting::JetstreamCursor))->toBe(NOW_US - 8_000_000);
});

it('keeps progress and reports the error when the connection drops', function (): void {
    Setting::put(Setting::JetstreamCursor, NOW_US - 10_000_000);
    fakeStream([jetstreamPost(['laravel'], timeUs: NOW_US - 9_000_000)], failAfterEvents: true);

    $result = catchUp();

    expect($result->error)->toBe('Connection dropped.')
        ->and($result->stored)->toBe(1)
        ->and(Setting::get(Setting::JetstreamCursor))->toBe(NOW_US - 9_000_000);
});

it('reports a gap when the replay starts well after the cursor', function (): void {
    Setting::put(Setting::JetstreamCursor, NOW_US - 3_600_000_000);
    fakeStream([jetstreamPost(['laravel'], timeUs: NOW_US - 600_000_000)]);

    expect(catchUp()->gapSeconds)->toBe(3000);
});

it('skips the stream and moves the cursor to now when nothing is followed', function (): void {
    Hashtag::query()->delete();
    Setting::put(Setting::JetstreamCursor, NOW_US - 10_000_000);
    $stream = fakeStream([jetstreamPost(['laravel'], timeUs: NOW_US - 9_000_000)]);

    catchUp();

    expect($stream->requestedCursors)->toBe([])
        ->and(Setting::get(Setting::JetstreamCursor))->toBe(NOW_US);
});

it('replays when only accounts are followed', function (): void {
    Hashtag::query()->delete();
    AccountFilter::factory()->for(Author::factory()->create(['did' => 'did:plc:fan']))->create();
    Setting::put(Setting::JetstreamCursor, NOW_US - 10_000_000);
    fakeStream([jetstreamPost(did: 'did:plc:fan', timeUs: NOW_US - 9_000_000), jetstreamPost(timeUs: NOW_US)]);

    expect(catchUp()->stored)->toBe(1);
});

it('does not run while another run holds the lock', function (): void {
    Setting::put(Setting::JetstreamCursor, NOW_US - 10_000_000);
    $stream = fakeStream([]);
    $lock = CatchUpJetstream::lock();
    $lock->get();

    expect(CatchUpJetstream::isRunning())->toBeTrue()
        ->and(catchUp())->toBeNull()
        ->and($stream->requestedCursors)->toBe([]);

    $lock->release();

    expect(CatchUpJetstream::isRunning())->toBeFalse();
});

it('does not apply tag changes to posts stored earlier', function (): void {
    Setting::put(Setting::JetstreamCursor, NOW_US - 10_000_000);
    fakeStream([jetstreamPost(['laravel', 'php'], timeUs: NOW_US)]);
    catchUp();

    Hashtag::factory()->create(['tag' => 'php']);
    Hashtag::query()->where('tag', 'laravel')->update(['type' => 'block']);

    expect(Post::query()->sole()->hashtags->pluck('tag')->all())->toBe(['laravel']);
});
