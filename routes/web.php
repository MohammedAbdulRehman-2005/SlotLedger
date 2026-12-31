<?php

declare(strict_types=1);
use App\Events;
use App\Http\Active;
use App\Http\EventRequest;
use App\Http\PaymentController;
use App\Journal;
use App\Models\Event;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => app()->environment('production') ? response()->json(['service'=>'SlotLedger API']) : view('index'));
Route::get('/ready', function () {
    DB::table('inventory')->first();

    return ['ready' => true];
});
Route::prefix('api')->group(function () {
    Route::get('session', fn (Request $r) => ['user' => $r->user(), 'csrf' => csrf_token(), 'now' => time(), 'test' => app()->environment('integration')]);
    Route::post('register', function (Request $r) {
        $data = $r->validate(['name' => 'required|string|max:100', 'email' => 'required|email|max:255|unique:users', 'password' => 'required|string|min:12|max:72']);
        Auth::login(User::create($data)->refresh());
        $r->session()->regenerate();

        return Auth::user();
    })->middleware('throttle:10,1');
    Route::post('login', function (Request $r) {
        $data = $r->validate(['email' => 'required|email', 'password' => 'required|string']);
        abort_unless(Auth::attempt($data + ['suspended' => false]), 422, 'Sign-in failed.');
        $r->session()->regenerate();

        return Auth::user();
    })->middleware('throttle:10,1');
    Route::post('logout', function (Request $r) {
        Auth::logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();

        return response()->noContent();
    });
    Route::get('events', fn () => Events::listing()->where('published', true)->where('ends_at', '>', now())->get());
    Route::get('events/{event}', function (Event $event) {
        abort_unless($event->published || Gate::allows('manage', $event), 404);

        return (array) Events::listing()->where('event_id', $event->id)->first();
    });
    Route::middleware(['auth', Active::class, 'throttle:120,1,api'])->group(function () {
        Route::post('organizer-request', function (Request $request) {
            return DB::transaction(function () use ($request) {
                $user = User::lockForUpdate()->findOrFail($request->user()->id);
                abort_unless($user->role === 'attendee' && ! $user->suspended, 403);
                if (! $user->organizer_requested_at) {
                    $user->organizer_requested_at = now();
                    $user->save();
                    Journal::record('organizer.requested', $user->id);
                }

                return response()->noContent();
            });
        });
        Route::get('manage', function () {
            Gate::authorize('create', Event::class);

            return Events::listing()->where('user_id', auth()->id())->get();
        });
        Route::post('events', fn (EventRequest $r, Events $events) => $events->save($r->validated(), auth()->id()));
        Route::put('events/{event}', fn (EventRequest $r, Event $event, Events $events) => $events->save($r->validated(), auth()->id(), $event));
        Route::patch('users/{user}', function (Request $r, User $user) {
            abort_unless(auth()->user()->role === 'admin' && $user->role !== 'admin', 403);
            $fields = $r->validate(['role' => 'sometimes|in:organizer,attendee', 'suspended' => 'sometimes|boolean']);

            return DB::transaction(function () use ($user, $fields) {
                $user = User::lockForUpdate()->findOrFail($user->id);
                abort_if($user->role === 'admin', 403);
                if (isset($fields['role'])) {
                    $user->organizer_requested_at = null;
                }
                $user->forceFill($fields)->save();
                Journal::record('access.changed', $user->id, $fields);

                return $user;
            });
        });
        require __DIR__.'/actions.php';
    });
});
Route::post('/hooks/razorpay',[PaymentController::class, 'hook']);
