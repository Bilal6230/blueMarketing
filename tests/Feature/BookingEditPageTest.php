<?php

namespace Tests\Feature;

use App\Http\Controllers\BookingController;
use App\Models\Booking;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use Spatie\Permission\Exceptions\UnauthorizedException;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class BookingEditPageTest extends TestCase
{
    private User $user;
    private int $projectId;
    private int $otherProjectId;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');
        config()->set('app.url', 'http://localhost');
        app('url')->forceRootUrl('http://localhost');

        $this->createSchema();
        DB::table('head_accountings')->insert(['id' => 6, 'name' => 'Brokers', 'is_active' => 1]);
        DB::table('settings')->insert([
            ['key' => 'app_name', 'value' => 'Blue Marketing'],
            ['key' => 'app_favicon', 'value' => 'favicon.png'],
            ['key' => 'app_logo', 'value' => 'logo.png'],
            ['key' => 'app_short_name', 'value' => 'BM'],
            ['key' => 'app_loading_gif', 'value' => 'loading.gif'],
        ]);
        $this->user = User::factory()->create(['status_id' => 1]);
        $this->projectId = DB::table('projects')->insertGetId(['project' => 'A Long Demonstration Project Name']);
        $this->otherProjectId = DB::table('projects')->insertGetId(['project' => 'Other Project']);
        $group = DB::table('subhead_accountings')->insertGetId(['name' => 'Broker Group']);
        foreach ([$this->projectId, $this->otherProjectId] as $projectId) {
            $mapping = DB::table('project_head_subheads')->insertGetId([
                'project_id' => $projectId, 'head_accounting_id' => 6, 'subhead_accounting_id' => $group,
            ]);
            DB::table('projects')->where('id', $projectId)->update([
                'financial_account_mappings' => json_encode(['booking.broker' => $mapping], JSON_THROW_ON_ERROR),
            ]);
        }
    }

    public function test_authorized_controller_loads_broker_only_edit_page_with_project_brokers(): void
    {
        $booking = $this->createBooking();

        $view = $this->callEditController($booking->id, $this->projectId);

        $this->assertInstanceOf(View::class, $view);
        $this->assertSame('admin.booking.edit', $view->name());
        $hydrated = $view->getData()['booking'];
        $this->assertTrue($hydrated->relationLoaded('project'));
        $this->assertTrue($hydrated->relationLoaded('customer'));
        $this->assertTrue($hydrated->relationLoaded('plot'));
        $this->assertTrue($hydrated->relationLoaded('broker'));
        $this->assertCount(1, $view->getData()['brokers']);
        $this->assertEquals(25000, $hydrated->dicount_value);

        $html = file_get_contents(resource_path('views/admin/booking/edit.blade.php'));
        $this->assertStringContainsString('$booking->dicount_value', $html);
        $this->assertStringNotContainsString('$booking->discount_value', $html);
        $this->assertStringContainsString('Customer changes must be completed through File Transfer.', $html);
        $this->assertStringContainsString('<form', $html);
        $this->assertSame(1, substr_count($html, 'Save Changes'));
        $this->assertStringNotContainsString('Save Broker Change', $html);
        $this->assertStringNotContainsString('Save Pricing Change', $html);
        $this->assertStringContainsString('Confirm Booking Update', $html);
        $sweetAlertAsset = "asset('template/admin/plugins/sweetalert2/sweetalert2.all.min.js')";
        $this->assertStringContainsString($sweetAlertAsset, $html);
        $this->assertStringContainsString('$.blueUiFeedback.prompt', $html);
        $this->assertStringContainsString('$.blueUiFeedback.confirm', $html);
        foreach (['Current Sale Price', 'Paid To Date', 'Current Outstanding', 'Estimated New Outstanding', 'Estimated Refund Due'] as $removedLabel) {
            $this->assertStringNotContainsString('<label>' . $removedLabel . '</label>', $html);
        }
        $this->assertStringNotContainsString('id="pricing_reason"', $html);
        $this->assertStringNotContainsString('<textarea id="pricing_reason"', $html);
        $this->assertStringContainsString('name="reason" id="amendment_reason"', $html);
        $this->assertStringContainsString("input:'textarea'", $html);
        $this->assertStringContainsString("inputLabel:'Reason for pricing change'", $html);
        $leftCardStart = strpos($html, 'id="booking-form-card-body"');
        $saveButton = strpos($html, '>Save Changes</button>');
        $formEnd = strpos($html, '</form>', $leftCardStart);
        $this->assertNotFalse($leftCardStart);
        $this->assertGreaterThan($leftCardStart, $saveButton);
        $this->assertNotFalse($formEnd);
        $this->assertLessThan($formEnd, $saveButton);
        $this->assertStringContainsString('id="bm-booking-buyer"', $html);
        $this->assertStringContainsString('id="bm-booking-price"', $html);
        $this->assertStringContainsString('id="pricing"', $html);
        $this->assertStringContainsString("name=\"broker_id\"", $html);
        $this->assertStringContainsString('type="date" class="form-control" id="booking_date" name="booking_date"', $html);
        $this->assertStringContainsString('name="expected_booking_date"', $html);
        $this->assertStringContainsString('id="status" name="status"', $html);
        $this->assertStringContainsString('name="expected_status"', $html);
        $this->assertStringContainsString("booking_date: 'Booking Date'", $html);
        $this->assertStringContainsString("status: 'Status'", $html);
        $this->assertStringContainsString('name="expected_{{ $field }}"', $html);
        $this->assertStringContainsString("'dicount_value', 'total_price'", $html);
        $this->assertStringNotContainsString("name=\"total_price\"", $html);
        $this->assertSame(1, substr_count($html, 'name="plot_rate"'));
    }

    public function test_other_project_booking_cannot_be_opened(): void
    {
        $booking = $this->createBooking(['project_id' => $this->otherProjectId]);

        $this->expectException(ModelNotFoundException::class);
        $this->callEditController($booking->id, $this->projectId);
    }

    public function test_cancelled_booking_cannot_be_opened(): void
    {
        $booking = $this->createBooking(['cancel_status' => '1']);

        $this->expectException(ModelNotFoundException::class);
        $this->callEditController($booking->id, $this->projectId);
    }

    public function test_inactive_booking_edit_reports_disabled_pricing_with_safe_message(): void
    {
        $booking = $this->createBooking(['status' => 'inactive']);
        $view = $this->callEditController($booking->id, $this->projectId);
        $lifecycle = $view->getData()['pricingLifecycle'];
        $blade = file_get_contents(resource_path('views/admin/booking/edit.blade.php'));

        $this->assertFalse($lifecycle['pricing_edit_allowed']);
        $this->assertContains('BOOKING_NOT_ACTIVE', $lifecycle['pricing_block_reasons']);
        $this->assertStringContainsString("'BOOKING_NOT_ACTIVE' => 'Booking is inactive.'", $blade);
        $this->assertStringContainsString('@disabled(!$pricingEnabled)', $blade);
    }

    public function test_unauthorized_user_cannot_open_route(): void
    {
        $booking = $this->createBooking();
        $request = Request::create(route('booking.edit', ['id' => $booking->id], false), 'GET');
        $this->actingAs($this->user);

        $this->expectException(UnauthorizedException::class);
        app(PermissionMiddleware::class)->handle($request, fn () => response('opened'), 'update booking');
    }

    public function test_edit_route_is_get_only_and_requires_update_booking_permission(): void
    {
        $route = app('router')->getRoutes()->getByName('booking.edit');

        $this->assertNotNull($route);
        $this->assertSame(['GET', 'HEAD'], $route->methods());
        $this->assertContains('permission:update booking|update booking price', $route->gatherMiddleware());
    }

    public function test_update_route_is_put_only_and_requires_update_plot_permission(): void
    {
        $route = app('router')->getRoutes()->getByName('booking.update');

        $this->assertNotNull($route);
        $this->assertSame(['PUT'], $route->methods());
        $this->assertContains('permission:update booking|update booking price', $route->gatherMiddleware());
    }

    public function test_old_pricing_mutation_route_is_removed(): void
    {
        $route = app('router')->getRoutes()->getByName('booking.pricing.update');
        $this->assertNull($route);
    }

    public function test_unauthenticated_pricing_update_uses_normal_auth_redirect(): void
    {
        $booking = $this->createBooking();
        $this->withCookie('selected_action', (string) $this->projectId)
            ->put(route('booking.update', ['id' => $booking->id], false), [])
            ->assertRedirect(route('login'));
    }

    public function test_legacy_price_get_redirects_authorized_user_to_safe_edit_section(): void
    {
        $booking = $this->createBooking();
        $permission = Permission::create(['name' => 'update booking price', 'guard_name' => 'web']);
        $this->user->givePermissionTo($permission);

        $this->actingAs($this->user)->withCookie('selected_action', (string) $this->projectId)
            ->get(route('booking.price.update', ['id' => $booking->id], false))
            ->assertRedirect(route('booking.edit', ['id' => $booking->id], false) . '#pricing');
    }

    public function test_edit_permission_matrix_keeps_broker_and_pricing_actions_independent(): void
    {
        $booking = $this->createBooking();
        $pricing = Permission::create(['name' => 'update booking price', 'guard_name' => 'web']);
        $broker = Permission::create(['name' => 'update booking', 'guard_name' => 'web']);

        $this->actingAs($this->user)->withCookie('selected_action', (string) $this->projectId)
            ->get(route('booking.edit', ['id' => $booking->id], false))->assertForbidden();

        $this->user->givePermissionTo($broker);
        $request = Request::create(route('booking.edit', ['id' => $booking->id], false), 'GET');
        $this->assertSame('opened', app(PermissionMiddleware::class)->handle($request, fn () => 'opened', 'update booking|update booking price'));
        $this->actingAs($this->user)->withCookie('selected_action', (string) $this->projectId)
            ->put(route('booking.update', ['id' => $booking->id], false), $this->updatePayload($booking, ['plot_rate' => '550000', 'reason' => 'Test']))->assertSessionHasErrors('booking');

        $this->user->revokePermissionTo($broker);
        $this->user->givePermissionTo($pricing);
        $this->assertSame('opened', app(PermissionMiddleware::class)->handle($request, fn () => 'opened', 'update booking|update booking price'));
        $this->actingAs($this->user)->withCookie('selected_action', (string) $this->projectId)
            ->put(route('booking.update', ['id' => $booking->id], false), $this->updatePayload($booking))->assertSessionHasNoErrors();

        $this->user->givePermissionTo($broker);
        $this->assertSame('opened', app(PermissionMiddleware::class)->handle($request, fn () => 'opened', 'update booking|update booking price'));
    }

    public function test_price_only_form_submits_current_metadata_and_can_save_pricing(): void
    {
        $booking = $this->createBooking();
        $this->seedOriginalSale($booking);
        $this->user->givePermissionTo(Permission::create(['name' => 'update booking price', 'guard_name' => 'web']));
        DB::table('booking_details')->insert([
            'booking_id' => $booking->id, 'installment_details' => 'Due',
            'amount' => 100000, 'due_date' => '2026-10-01',
        ]);

        $page = $this->actingAs($this->user)->withCookie('selected_action', (string) $this->projectId)
            ->get(route('booking.edit', ['id' => $booking->id], false));
        $page->assertOk();
        $html = $page->getContent();
        $this->assertStringContainsString('<input type="hidden" name="booking_date" value="2026-09-08">', $html);
        $this->assertStringContainsString('<input type="hidden" name="status" value="active">', $html);
        $this->assertStringContainsString('<input type="hidden" name="broker_id" value="' . $booking->broker_id . '">', $html);

        $accountingBefore = $this->snapshot(array_diff($this->protectedTables(), ['booking_details']));
        $original = $booking->fresh();
        $payload = [
            'project_id' => (string) $original->project_id,
            'customer_id' => (string) $original->customer_id,
            'plot_id' => (string) $original->plot_id,
            'plot_type' => (string) $original->plot_type,
            'plot_size' => (string) $original->plot_size,
            'expected_updated_at' => $original->updated_at?->format('Y-m-d H:i:s.u'),
            'expected_broker_id' => $original->broker_id,
            'expected_booking_date' => \Carbon\Carbon::parse($original->booking_date)->format('Y-m-d H:i:s'),
            'expected_status' => $original->status,
            'booking_date' => \Carbon\Carbon::parse($original->booking_date)->format('Y-m-d'),
            'status' => $original->status,
            'broker_id' => $original->broker_id,
            'expected_plot_rate' => (string) $original->plot_rate,
            'expected_is_park' => (string) $original->is_park,
            'expected_park_facing' => (string) $original->park_facing,
            'expected_is_corner' => (string) $original->is_corner,
            'expected_carner_price' => (string) $original->carner_price,
            'expected_dicount_value' => (string) $original->dicount_value,
            'expected_total_price' => (string) $original->total_price,
            'expected_paid_to_date' => '0.00',
            'plot_rate' => '600000',
            'is_park' => (string) $original->is_park,
            'park_facing' => (string) $original->park_facing,
            'is_corner' => (string) $original->is_corner,
            'carner_price' => (string) $original->carner_price,
            'dicount_value' => (string) $original->dicount_value,
            'reason' => 'Price-only browser amendment',
        ];

        $this->actingAs($this->user)->withCookie('selected_action', (string) $this->projectId)
            ->put(route('booking.update', ['id' => $booking->id], false), $payload)
            ->assertRedirect(route('booking.plot.index'))->assertSessionHasNoErrors();

        $updated = $booking->fresh();
        $this->assertSame('2026-09-08', \Carbon\Carbon::parse($updated->booking_date)->format('Y-m-d'));
        $this->assertSame('active', $updated->status);
        $this->assertSame((int) $original->broker_id, (int) $updated->broker_id);
        $this->assertOriginalSaleMatches($updated, (string) $updated->total_price, '2026-09-08');
        $this->assertNotSame($accountingBefore, $this->snapshot(array_diff($this->protectedTables(), ['booking_details'])));
        $this->assertSame(0, \App\Models\BookingDetail::where('booking_id', $booking->id)->count());
    }

    public function test_save_visibility_respects_effective_permissions_when_pricing_is_blocked(): void
    {
        $booking = $this->createBooking(['status' => 'inactive']);
        $pricing = Permission::create(['name' => 'update booking price', 'guard_name' => 'web']);
        $broker = Permission::create(['name' => 'update booking', 'guard_name' => 'web']);

        $this->user->givePermissionTo($pricing);
        $priceOnly = $this->actingAs($this->user)->withCookie('selected_action', (string) $this->projectId)
            ->get(route('booking.edit', ['id' => $booking->id], false));
        $priceOnly->assertOk()->assertDontSee('Save Changes');

        $this->user->revokePermissionTo($pricing);
        $this->user->givePermissionTo($broker);
        $metadata = $this->actingAs($this->user)->withCookie('selected_action', (string) $this->projectId)
            ->get(route('booking.edit', ['id' => $booking->id], false));
        $metadata->assertOk()->assertSee('Save Changes')->assertSee('Confirm Booking Update');
        $this->assertStringContainsString('const bookingDate = $(\'#booking_date\')[0];', $metadata->getContent());
        $this->assertStringContainsString('const status = $(\'#status\')[0];', $metadata->getContent());
    }

    public function test_unauthenticated_update_is_blocked(): void
    {
        $booking = $this->createBooking();

        $this->withCookie('selected_action', (string) $this->projectId)
            ->put('/admin/booking/' . $booking->id, $this->updatePayload($booking))
            ->assertRedirect();
    }

    public function test_unauthorized_update_returns_forbidden(): void
    {
        $booking = $this->createBooking();

        $this->actingAs($this->user)
            ->withCookie('selected_action', (string) $this->projectId)
            ->put(route('booking.update', ['id' => $booking->id], false), $this->updatePayload($booking))
            ->assertForbidden();
    }

    public function test_valid_project_broker_is_the_only_changed_value_and_accounting_is_untouched(): void
    {
        $booking = $this->createBooking();
        $newBroker = $this->createBroker('New Broker', $this->projectId);
        $this->authorizeUpdate();
        $tables = ['customer_ledger', 'journal_vouchers', 'journal_voucher_details', 'ledgers', 'project_head_subheads', 'booking_details', 'booking_vouchers'];
        $before = $this->snapshot($tables);
        $bookingBefore = $booking->fresh()->getAttributes();

        $this->actingAs($this->user)
            ->withCookie('selected_action', (string) $this->projectId)
            ->put(route('booking.update', ['id' => $booking->id], false), $this->updatePayload($booking, ['broker_id' => $newBroker]))
            ->assertRedirect(route('booking.plot.index'))
            ->assertSessionHas('success', 'Booking updated successfully.');

        $after = $booking->fresh()->getAttributes();
        $this->assertSame($newBroker, (int) $after['broker_id']);
        foreach ($bookingBefore as $key => $value) {
            if (!in_array($key, ['broker_id', 'updated_at'], true)) {
                $this->assertSame($value, $after[$key], $key . ' changed');
            }
        }
        $this->assertSame($before, $this->snapshot($tables));
        $audit = DB::table('booking_edit_audits')->sole();
        $this->assertSame('broker_update', $audit->operation);
        $this->assertSame($this->user->id, (int) $audit->user_id);
        $this->assertSame((int) $bookingBefore['broker_id'], json_decode($audit->old_values, true)['broker_id']);
        $this->assertSame($newBroker, json_decode($audit->new_values, true)['broker_id']);
    }

    public function test_same_broker_is_a_true_no_op_and_nullable_broker_is_allowed(): void
    {
        $booking = $this->createBooking();
        $this->authorizeUpdate();
        $originalUpdatedAt = $booking->updated_at->format('Y-m-d H:i:s.u');

        $this->actingAs($this->user)->withCookie('selected_action', (string) $this->projectId)
            ->put(route('booking.update', ['id' => $booking->id], false), $this->updatePayload($booking))
            ->assertSessionHasNoErrors();
        $this->assertSame($originalUpdatedAt, $booking->fresh()->updated_at->format('Y-m-d H:i:s.u'));
        $this->assertSame(0, DB::table('booking_edit_audits')->count());

        $this->actingAs($this->user)->withCookie('selected_action', (string) $this->projectId)
            ->put(route('booking.update', ['id' => $booking->id], false), $this->updatePayload($booking->fresh(), ['broker_id' => null]))
            ->assertSessionHasNoErrors();
        $this->assertNull($booking->fresh()->broker_id);
    }

    public function test_existing_schedule_does_not_block_broker_metadata_update(): void
    {
        $booking = $this->createBooking();
        $newBroker = $this->createBroker('Schedule Safe Broker', $this->projectId);
        DB::table('booking_details')->insert(['id' => 1]);
        $this->authorizeUpdate();

        $this->actingAs($this->user)->withCookie('selected_action', (string) $this->projectId)
            ->put(route('booking.update', ['id' => $booking->id], false), $this->updatePayload($booking, ['broker_id' => $newBroker]))
            ->assertSessionHasNoErrors();

        $this->assertSame($newBroker, (int) $booking->fresh()->broker_id);
        $this->assertSame(1, \App\Models\BookingDetail::count());
    }

    public function test_booking_date_only_update_preserves_schedule_and_accounting(): void
    {
        $booking = $this->createBooking();
        $this->seedOriginalSale($booking);
        DB::table('booking_details')->insert(['booking_id' => $booking->id, 'installment_details' => 'Due', 'amount' => 100000, 'due_date' => '2026-10-01']);
        $this->authorizeUpdate();
        $scheduleBefore = $this->snapshot(['booking_details']);
        $accountingBefore = $this->snapshot(array_diff($this->protectedTables(), ['booking_details']));

        $this->actingAs($this->user)->withCookie('selected_action', (string) $this->projectId)
            ->put(route('booking.update', ['id' => $booking->id], false), $this->updatePayload($booking, ['booking_date' => '2026-09-20']))
            ->assertRedirect(route('booking.plot.index'))->assertSessionHasNoErrors();

        $this->assertSame('2026-09-20', \Carbon\Carbon::parse($booking->fresh()->booking_date)->format('Y-m-d'));
        $this->assertSame($scheduleBefore, $this->snapshot(['booking_details']));
        $this->assertOriginalSaleMatches($booking->fresh(), (string) $booking->total_price, '2026-09-20');
        $this->assertNotSame($accountingBefore, $this->snapshot(array_diff($this->protectedTables(), ['booking_details'])));
        $audit = json_decode(DB::table('booking_edit_audits')->sole()->new_values, true);
        $this->assertSame('2026-09-20', $audit['booking_date']);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('statusTransitions')]
    public function test_status_only_update_works_both_ways_and_preserves_schedule_and_accounting(string $from, string $to): void
    {
        $booking = $this->createBooking(['status' => $from]);
        DB::table('booking_details')->insert(['booking_id' => $booking->id, 'installment_details' => 'Due', 'amount' => 100000, 'due_date' => '2026-10-01']);
        $this->authorizeUpdate();
        $scheduleBefore = $this->snapshot(['booking_details']);
        $accountingBefore = $this->snapshot(array_diff($this->protectedTables(), ['booking_details']));

        $this->actingAs($this->user)->withCookie('selected_action', (string) $this->projectId)
            ->put(route('booking.update', ['id' => $booking->id], false), $this->updatePayload($booking, ['status' => $to]))
            ->assertRedirect(route('booking.plot.index'))->assertSessionHasNoErrors();

        $this->assertSame($to, $booking->fresh()->status);
        $this->assertSame($scheduleBefore, $this->snapshot(['booking_details']));
        $this->assertSame($accountingBefore, $this->snapshot(array_diff($this->protectedTables(), ['booking_details'])));
        $audit = json_decode(DB::table('booking_edit_audits')->sole()->new_values, true);
        $this->assertSame($to, $audit['status']);
    }

    public static function statusTransitions(): array
    {
        return ['active to inactive' => ['active', 'inactive'], 'inactive to active' => ['inactive', 'active']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('metadataStaleSnapshots')]
    public function test_stale_date_or_status_snapshot_is_rejected(string $expectedField, string $databaseField, string $databaseValue): void
    {
        $booking = $this->createBooking();
        $payload = $this->updatePayload($booking, ['booking_date' => '2026-09-20']);
        $timestamp = $booking->updated_at->format('Y-m-d H:i:s');
        DB::table('bookings')->where('id', $booking->id)->update([$databaseField => $databaseValue, 'updated_at' => $timestamp]);
        $payload['expected_updated_at'] = $booking->fresh()->updated_at?->format('Y-m-d H:i:s.u');
        $this->authorizeUpdate();
        $before = $this->snapshot($this->protectedTables());

        $this->actingAs($this->user)->withCookie('selected_action', (string) $this->projectId)
            ->put(route('booking.update', ['id' => $booking->id], false), $payload)
            ->assertSessionHasErrors('booking');

        $this->assertNotSame($payload[$expectedField === 'expected_booking_date' ? 'booking_date' : 'status'], (string) $booking->fresh()->{$databaseField});
        $this->assertSame($before, $this->snapshot($this->protectedTables()));
        $this->assertSame(0, DB::table('booking_edit_audits')->count());
    }

    public static function metadataStaleSnapshots(): array
    {
        return [
            'booking date' => ['expected_booking_date', 'booking_date', '2026-09-15 00:00:00'],
            'status' => ['expected_status', 'status', 'inactive'],
        ];
    }

    public function test_pricing_change_on_inactive_booking_remains_blocked(): void
    {
        $booking = $this->createBooking(['status' => 'inactive']);
        $this->user->givePermissionTo(Permission::create(['name' => 'update booking price', 'guard_name' => 'web']));
        $before = $booking->fresh()->getAttributes();
        $accountingBefore = $this->snapshot($this->protectedTables());

        $this->actingAs($this->user)->withCookie('selected_action', (string) $this->projectId)
            ->put(route('booking.update', ['id' => $booking->id], false), $this->updatePayload($booking, [
                'plot_rate' => '600000', 'reason' => 'Must remain blocked', 'expected_paid_to_date' => '0.00',
            ]))->assertSessionHasErrors('booking');

        $this->assertSame($before, $booking->fresh()->getAttributes());
        $this->assertSame($accountingBefore, $this->snapshot($this->protectedTables()));
    }

    public function test_legacy_null_updated_at_booking_loads_and_updates_without_accounting_mutation(): void
    {
        $booking = $this->createBooking();
        $newBroker = $this->createBroker('Legacy Booking Broker', $this->projectId);
        DB::table('bookings')->where('id', $booking->id)->update(['updated_at' => null]);
        $booking = $booking->fresh();
        $this->assertNull($booking->updated_at);
        $view = $this->callEditController($booking->id, $this->projectId);
        $this->assertNull($view->getData()['booking']->updated_at);
        $this->authorizeUpdate();
        $tables = $this->protectedTables();
        $before = $this->snapshot($tables);

        $this->actingAs($this->user)->withCookie('selected_action', (string) $this->projectId)
            ->put(route('booking.update', ['id' => $booking->id], false), $this->updatePayload($booking, ['broker_id' => $newBroker]))
            ->assertSessionHasNoErrors();

        $this->assertSame($newBroker, (int) $booking->fresh()->broker_id);
        $this->assertSame($before, $this->snapshot($tables));
    }

    public function test_null_expected_timestamp_rejects_when_database_timestamp_becomes_non_null(): void
    {
        $booking = $this->createBooking();
        $newBroker = $this->createBroker('Null Race Broker', $this->projectId);
        DB::table('bookings')->where('id', $booking->id)->update(['updated_at' => null]);
        $booking = $booking->fresh();
        $payload = $this->updatePayload($booking, ['broker_id' => $newBroker]);
        DB::table('bookings')->where('id', $booking->id)->update(['updated_at' => '2026-09-10 00:00:00']);
        $this->authorizeUpdate();
        $before = $this->snapshot($this->protectedTables());

        $this->actingAs($this->user)->withCookie('selected_action', (string) $this->projectId)
            ->put(route('booking.update', ['id' => $booking->id], false), $payload)
            ->assertSessionHasErrors('booking');

        $this->assertNotSame($newBroker, (int) $booking->fresh()->broker_id);
        $this->assertSame($before, $this->snapshot($this->protectedTables()));
    }

    public function test_expected_broker_snapshot_blocks_same_timestamp_race(): void
    {
        $booking = $this->createBooking();
        $brokerTwo = $this->createBroker('Concurrent Broker', $this->projectId);
        $brokerThree = $this->createBroker('Requested Broker', $this->projectId);
        $payload = $this->updatePayload($booking, ['broker_id' => $brokerThree]);
        $sameTimestamp = $booking->updated_at->format('Y-m-d H:i:s');
        DB::table('bookings')->where('id', $booking->id)->update([
            'broker_id' => $brokerTwo,
            'updated_at' => $sameTimestamp,
        ]);
        $this->authorizeUpdate();
        $before = $this->snapshot($this->protectedTables());

        $this->actingAs($this->user)->withCookie('selected_action', (string) $this->projectId)
            ->put(route('booking.update', ['id' => $booking->id], false), $payload)
            ->assertSessionHasErrors('booking');

        $this->assertSame($brokerTwo, (int) $booking->fresh()->broker_id);
        $this->assertSame($before, $this->snapshot($this->protectedTables()));
    }

    public function test_cross_project_random_and_unmapped_brokers_are_rejected(): void
    {
        $booking = $this->createBooking();
        $crossProjectBroker = $this->createBroker('Other Broker', $this->otherProjectId);
        $unmappedBroker = DB::table('subhead_accountings')->insertGetId(['name' => 'Unmapped Broker']);
        $this->authorizeUpdate();

        foreach ([$crossProjectBroker, $unmappedBroker, 999999] as $brokerId) {
            $this->actingAs($this->user)->withCookie('selected_action', (string) $this->projectId)
                ->from(route('booking.edit', ['id' => $booking->id], false))
                ->put(route('booking.update', ['id' => $booking->id], false), $this->updatePayload($booking, ['broker_id' => $brokerId]))
                ->assertSessionHasErrors('booking');
            $this->assertSame((int) $booking->broker_id, (int) $booking->fresh()->broker_id);
        }
        $this->assertSame(0, DB::table('booking_edit_audits')->count());
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('immutableTamperingProvider')]
    public function test_immutable_and_financial_tampering_is_rejected(string $field, $value): void
    {
        $booking = $this->createBooking();
        $this->authorizeUpdate();
        $before = $booking->fresh()->getAttributes();

        $response = $this->actingAs($this->user)->withCookie('selected_action', (string) $this->projectId)
            ->from(route('booking.edit', ['id' => $booking->id], false))
            ->put(route('booking.update', ['id' => $booking->id], false), $this->updatePayload($booking, [$field => $value]));

        $response->assertSessionHasErrors(in_array($field, ['plot_rate', 'park_facing', 'carner_price', 'dicount_value'], true) ? 'booking' : $field);
        $this->assertSame($before, $booking->fresh()->getAttributes());
        if ($field === 'customer_id') {
            $this->assertStringContainsString('File Transfer', session('errors')->first('customer_id'));
        }
    }

    public static function immutableTamperingProvider(): array
    {
        return collect(['project_id', 'customer_id', 'plot_id', 'plot_type', 'plot_size', 'plot_rate', 'is_park', 'park_facing', 'is_corner', 'carner_price', 'dicount_value', 'total_price'])
            ->mapWithKeys(fn ($field) => [$field => [$field, '999']])
            ->all();
    }

    public function test_stale_update_cross_project_cancelled_and_deleted_bookings_are_not_changed(): void
    {
        $booking = $this->createBooking();
        $newBroker = $this->createBroker('New Broker', $this->projectId);
        $this->authorizeUpdate();
        $payload = $this->updatePayload($booking, ['broker_id' => $newBroker]);
        DB::table('bookings')->where('id', $booking->id)->update(['updated_at' => '2026-09-09 00:00:00']);

        $this->actingAs($this->user)->withCookie('selected_action', (string) $this->projectId)
            ->put(route('booking.update', ['id' => $booking->id], false), $payload)
            ->assertSessionHasErrors('booking');
        $this->assertNotSame($newBroker, (int) $booking->fresh()->broker_id);

        foreach ([
            $this->createBooking(['project_id' => $this->otherProjectId]),
            $this->createBooking(['cancel_status' => '1']),
        ] as $blocked) {
            $this->actingAs($this->user)->withCookie('selected_action', (string) $this->projectId)
                ->put(route('booking.update', ['id' => $blocked->id], false), $this->updatePayload($blocked))
                ->assertNotFound();
        }

        $deleted = $this->createBooking();
        $deleted->delete();
        $this->actingAs($this->user)->withCookie('selected_action', (string) $this->projectId)
            ->put(route('booking.update', ['id' => $deleted->id], false), $this->updatePayload($deleted))
            ->assertNotFound();
        $this->assertSame(0, DB::table('booking_edit_audits')->count());
    }

    public function test_loading_page_performs_no_accounting_mutations(): void
    {
        $booking = $this->createBooking();
        $before = [
            'customer_ledger' => DB::table('customer_ledger')->count(),
            'journal_vouchers' => DB::table('journal_vouchers')->count(),
            'journal_voucher_details' => DB::table('journal_voucher_details')->count(),
            'ledgers' => DB::table('ledgers')->count(),
            'booking_details' => \App\Models\BookingDetail::count(),
        ];

        $this->callEditController($booking->id, $this->projectId);

        foreach ($before as $table => $count) {
            $this->assertSame($count, DB::table($table)->count(), $table . ' was mutated');
        }
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('receiptStatusProvider')]
    public function test_exact_booking_receipt_status_policy(int $paymentType, $status, string $bucket, string $paid): void
    {
        $booking = $this->createBooking();
        $receiptId = $this->receipt($booking, '1000.00', $paymentType, $status);
        $before = $this->snapshot($this->protectedTables());
        $result = app(\App\Services\Booking\BookingPaidAmountResolver::class)->resolve($booking);
        $this->assertSame($paid, $result['paid_to_date']);
        $this->assertContains($receiptId, $result[$bucket]);
        $this->assertSame($before, $this->snapshot($this->protectedTables()));
    }

    public static function receiptStatusProvider(): array
    {
        return [
            'cash' => [1, null, 'counted_receipt_ids', '1000.00'],
            'passed bank' => [2, 1, 'counted_receipt_ids', '1000.00'],
            'pending bank' => [2, 0, 'excluded_pending_ids', '0.00'],
            'returned bank' => [2, 2, 'excluded_returned_ids', '0.00'],
            'bounced bank' => [2, 3, 'excluded_bounced_ids', '0.00'],
        ];
    }

    public function test_amendment_resets_schedule_and_preserves_all_accounting(): void
    {
        $booking = $this->createBooking();
        $this->seedOriginalSale($booking);
        $this->receipt($booking, '1000000.00', 1, null);
        DB::table('booking_details')->insert(['booking_id' => $booking->id, 'installment_details' => 'Due', 'amount' => 100000, 'due_date' => '2026-10-01']);
        $before = $this->snapshot(array_diff($this->protectedTables(), ['booking_details']));
        $payload = $this->updatePayload($booking, ['plot_rate' => '600000', 'reason' => 'Approved amendment', 'expected_paid_to_date' => '1000000.00']);
        $result = app(\App\Services\Booking\BookingAmendmentService::class)->update($booking->id, $this->projectId, $payload, false, true, $this->user->id);
        $this->assertSame(0, bccomp('6150000.00', (string) $booking->fresh()->total_price, 2));
        $this->assertSame('5150000.00', $result['new_outstanding']);
        $this->assertTrue($result['schedule_reset']);
        $this->assertSame(0, \App\Models\BookingDetail::where('booking_id', $booking->id)->count());
        $this->assertOriginalSaleMatches($booking->fresh(), '6150000.00', '2026-09-08');
        $this->assertNotSame($before, $this->snapshot(array_diff($this->protectedTables(), ['booking_details'])));
        $audit = DB::table('booking_edit_audits')->sole();
        $this->assertSame('booking_price_amendment', $audit->operation);
        $this->assertCount(1, json_decode($audit->old_values, true)['schedule_before']);
    }

    public function test_legacy_receipt_for_changed_owner_requires_exact_transfer_evidence(): void
    {
        $booking = $this->createBooking();
        $oldOwnerReceipt = $this->receipt($booking, '2000.00', 1, null);
        DB::table('customer_ledger')->where('id', $oldOwnerReceipt)->update(['customer_id' => 999]);
        $newOwnerReceipt = $this->receipt($booking, '3000.00', 1, null);
        // A changed customer ID alone is not proof of an authorized transfer.
        // The actual transfer lifecycle now has its own canonical integration tests.
        $this->expectExceptionMessage('PAYMENT_ATTRIBUTION_REQUIRED');
        app(\App\Services\Booking\BookingPaidAmountResolver::class)->resolve($booking);
    }

    public function test_resale_receipts_are_isolated_by_booking_id(): void
    {
        $oldBooking = $this->createBooking();
        $current = $this->createBooking(['plot_id' => $oldBooking->plot_id]);
        $oldReceipt = $this->receipt($oldBooking, '2000.00', 1, null);
        $currentReceipt = $this->receipt($current, '3000.00', 1, null);
        $result = app(\App\Services\Booking\BookingPaidAmountResolver::class)->resolve($current);
        $this->assertSame('3000.00', $result['paid_to_date']);
        $this->assertSame([$currentReceipt], $result['counted_receipt_ids']);
        $this->assertNotContains($oldReceipt, $result['counted_receipt_ids']);
    }

    public function test_unlinked_legacy_payment_blocks_pricing_but_not_broker(): void
    {
        $booking = $this->createBooking();
        DB::table('customer_ledger')->insert([
            'customer_id' => $booking->customer_id, 'project_id' => $booking->project_id,
            'plot_id' => $booking->plot_id, 'date' => '2026-09-09', 'transaction_type' => 'PPR',
            'payment_type' => 1, 'amount_in' => 0, 'amount_out' => 500, 'is_active' => 1,
        ]);
        $before = $this->snapshot($this->protectedTables());
        $service = app(\App\Services\Booking\BookingAmendmentService::class);
        try {
            $service->update($booking->id, $this->projectId,
                $this->updatePayload($booking, ['plot_rate' => '600000', 'reason' => 'Approved', 'expected_paid_to_date' => '0.00']),
                true, true, $this->user->id);
            $this->fail('Ambiguous receipt was accepted');
        } catch (\DomainException $exception) {
            $this->assertSame('PAYMENT_ATTRIBUTION_REQUIRED', $exception->getMessage());
        }
        $this->assertSame($before, $this->snapshot($this->protectedTables()));
        $this->assertSame(0, DB::table('booking_edit_audits')->count());
        $newBroker = $this->createBroker('Allowed Broker', $this->projectId);
        $result = $service->update($booking->id, $this->projectId, $this->updatePayload($booking, ['broker_id' => $newBroker]), true, false, $this->user->id);
        $this->assertTrue($result['changed']);
        $this->assertSame($newBroker, (int) $booking->fresh()->broker_id);
    }

    public function test_same_total_preserves_schedule_and_refund_requires_no_voucher(): void
    {
        $booking = $this->createBooking();
        $this->seedOriginalSale($booking);
        DB::table('booking_details')->insert(['booking_id' => $booking->id, 'installment_details' => 'Due', 'amount' => 100000, 'due_date' => '2026-10-01']);
        $service = app(\App\Services\Booking\BookingAmendmentService::class);
        $sameTotal = $service->update($booking->id, $this->projectId,
            $this->updatePayload($booking, ['plot_rate' => '510000', 'dicount_value' => '125000', 'reason' => 'Component change', 'expected_paid_to_date' => '0.00']),
            false, true, $this->user->id);
        $this->assertFalse($sameTotal['schedule_reset']);
        $this->assertSame(1, \App\Models\BookingDetail::count());
        $booking = $booking->fresh();
        $this->receipt($booking, '6000000.00', 1, null);
        $before = $this->snapshot(array_diff($this->protectedTables(), ['booking_details']));
        $refund = $service->update($booking->id, $this->projectId,
            $this->updatePayload($booking, ['plot_rate' => '400000', 'reason' => 'Approved reduction', 'expected_paid_to_date' => '6000000.00']),
            false, true, $this->user->id);
        $this->assertSame('0.00', $refund['new_outstanding']);
        $this->assertSame('1950000.00', $refund['refund_due']);
        $this->assertTrue($refund['schedule_reset']);
        $this->assertOriginalSaleMatches($booking->fresh(), (string) $booking->fresh()->total_price, '2026-09-08');
        $this->assertNotSame($before, $this->snapshot(array_diff($this->protectedTables(), ['booking_details'])));
    }

    public function test_broker_and_price_change_share_one_audit_and_transaction(): void
    {
        $booking = $this->createBooking();
        $this->seedOriginalSale($booking);
        $newBroker = $this->createBroker('Combined Broker', $this->projectId);
        $before = $this->snapshot($this->protectedTables());
        $result = app(\App\Services\Booking\BookingAmendmentService::class)->update($booking->id, $this->projectId,
            $this->updatePayload($booking, ['broker_id' => $newBroker, 'plot_rate' => '600000',
                'reason' => 'Combined approval', 'expected_paid_to_date' => '0.00']), true, true, $this->user->id);
        $this->assertTrue($result['price_changed']);
        $this->assertSame($newBroker, (int) $booking->fresh()->broker_id);
        $this->assertSame(1, DB::table('booking_edit_audits')->count());
        $this->assertSame('booking_price_amendment', DB::table('booking_edit_audits')->sole()->operation);
        $this->assertOriginalSaleMatches($booking->fresh(), (string) $booking->fresh()->total_price, '2026-09-08');
        $this->assertNotSame($before, $this->snapshot($this->protectedTables()));
    }

    public function test_stale_paid_snapshot_rejects_combined_change_without_mutation(): void
    {
        $booking = $this->createBooking();
        $newBroker = $this->createBroker('Stale Broker', $this->projectId);
        $payload = $this->updatePayload($booking, ['broker_id' => $newBroker, 'plot_rate' => '600000',
            'reason' => 'Combined approval', 'expected_paid_to_date' => '0.00']);
        $this->receipt($booking, '500.00', 1, null);
        $before = $this->snapshot($this->protectedTables());
        try {
            app(\App\Services\Booking\BookingAmendmentService::class)->update($booking->id, $this->projectId,
                $payload, true, true, $this->user->id);
            $this->fail('Stale payment snapshot was accepted');
        } catch (\DomainException $exception) {
            $this->assertSame('STALE_BOOKING', $exception->getMessage());
        }
        $this->assertSame($before, $this->snapshot($this->protectedTables()));
        $this->assertSame(0, DB::table('booking_edit_audits')->count());
    }

    public function test_forced_audit_failure_rolls_back_broker_price_and_schedule_with_safe_error(): void
    {
        $booking = $this->createBooking();
        $newBroker = $this->createBroker('Rollback Broker', $this->projectId);
        DB::table('booking_details')->insert(['booking_id' => $booking->id, 'installment_details' => 'Due', 'amount' => 100000, 'due_date' => '2026-10-01']);
        $beforeBooking = $booking->fresh()->getAttributes();
        $beforeSchedule = $this->snapshot(['booking_details']);
        $beforeAccounting = $this->snapshot(array_diff($this->protectedTables(), ['booking_details']));
        $this->authorizeUpdate();
        $this->user->givePermissionTo(Permission::create(['name' => 'update booking price', 'guard_name' => 'web']));
        DB::listen(function ($query) {
            if (stripos($query->sql, 'insert into "booking_edit_audits"') !== false) {
                throw new \RuntimeException('Deterministic audit-stage failure');
            }
        });

        $this->actingAs($this->user)->withCookie('selected_action', (string) $this->projectId)
            ->from(route('booking.edit', ['id' => $booking->id], false))
            ->put(route('booking.update', ['id' => $booking->id], false), $this->updatePayload($booking, [
                'broker_id' => $newBroker, 'plot_rate' => '600000', 'reason' => 'Approved combined change',
                'expected_paid_to_date' => '0.00',
            ]))->assertRedirect(route('booking.edit', ['id' => $booking->id], false))
            ->assertSessionHasErrors('booking');

        $this->assertSame($beforeBooking, $booking->fresh()->getAttributes());
        $this->assertSame($beforeSchedule, $this->snapshot(['booking_details']));
        $this->assertSame($beforeAccounting, $this->snapshot(array_diff($this->protectedTables(), ['booking_details'])));
        $this->assertSame(0, DB::table('booking_edit_audits')->count());
        $this->assertSame(0, DB::transactionLevel());
        $this->assertStringNotContainsString('Deterministic audit-stage failure', session('errors')->first('booking'));
    }

    /** One balanced, detail-linked original sale for amendment integration tests. */
    public function test_missing_original_sv_rejects_price_amendment_and_rolls_back(): void
    {
        $booking = $this->createBooking();
        DB::table('booking_details')->insert([
            'booking_id' => $booking->id, 'installment_details' => 'Due',
            'amount' => 100000, 'due_date' => '2026-10-01',
        ]);
        $before = $this->snapshot($this->protectedTables());
        $old = $booking->fresh()->getAttributes();

        try {
            app(\App\Services\Booking\BookingAmendmentService::class)->update(
                $booking->id, $this->projectId,
                $this->updatePayload($booking, ['plot_rate' => '600000',
                    'reason' => 'Missing SV rejection', 'expected_paid_to_date' => '0.00']),
                false, true, $this->user->id
            );
            $this->fail('Missing original Sales Voucher was accepted');
        } catch (\DomainException $exception) {
            $this->assertSame('BOOKING_SV_SOURCE_MISSING', $exception->getMessage());
        }
        $this->assertSame($old, $booking->fresh()->getAttributes());
        $this->assertSame($before, $this->snapshot($this->protectedTables()));
        $this->assertSame(0, DB::table('booking_edit_audits')->count());
    }

    public function test_duplicate_original_sv_rejects_date_change_and_rolls_back(): void
    {
        $booking = $this->createBooking();
        $this->seedOriginalSale($booking);
        DB::table('journal_vouchers')->insert([
            'project_id' => $this->projectId, 'type' => 'SV',
            'reference' => 'BOOKING-'.$booking->id,
            'date' => '2026-09-08',
            'total_debit' => $booking->total_price,
            'total_credit' => $booking->total_price,
        ]);
        $before = $this->snapshot($this->protectedTables());
        $old = $booking->fresh()->getAttributes();

        try {
            app(\App\Services\Booking\BookingAmendmentService::class)->update(
                $booking->id, $this->projectId,
                $this->updatePayload($booking, ['booking_date' => '2026-09-20']),
                true, false, $this->user->id
            );
            $this->fail('Ambiguous Sales Voucher source was accepted');
        } catch (\DomainException $exception) {
            $this->assertSame('BOOKING_SV_SOURCE_AMBIGUOUS', $exception->getMessage());
        }
        $this->assertSame($old, $booking->fresh()->getAttributes());
        $this->assertSame($before, $this->snapshot($this->protectedTables()));
        $this->assertSame(0, DB::table('booking_edit_audits')->count());
    }

    public function test_mismatched_original_sv_detail_rejects_price_amendment_and_rolls_back(): void
    {
        $booking = $this->createBooking();
        $this->seedOriginalSale($booking);
        $voucherId = DB::table('journal_vouchers')->where('reference', 'BOOKING-'.$booking->id)->value('id');
        DB::table('journal_voucher_details')->where('journal_voucher_id', $voucherId)
            ->where('debit', '>', 0)->update(['debit' => '100.00']);
        $before = $this->snapshot($this->protectedTables());
        $old = $booking->fresh()->getAttributes();

        try {
            app(\App\Services\Booking\BookingAmendmentService::class)->update(
                $booking->id, $this->projectId,
                $this->updatePayload($booking, ['plot_rate' => '600000',
                    'reason' => 'Mismatched SV rejection', 'expected_paid_to_date' => '0.00']),
                false, true, $this->user->id
            );
            $this->fail('Mismatched SV detail was accepted');
        } catch (\DomainException $exception) {
            $this->assertSame('BOOKING_SV_DETAIL_MISMATCH', $exception->getMessage());
        }
        $this->assertSame($old, $booking->fresh()->getAttributes());
        $this->assertSame($before, $this->snapshot($this->protectedTables()));
        $this->assertSame(0, DB::table('booking_edit_audits')->count());
    }

    private function seedOriginalSale(Booking $booking): void
    {
        $total = (string) $booking->total_price;
        $date = \Carbon\Carbon::parse($booking->booking_date)->format('Y-m-d');
        $boId = DB::table('customer_ledger')->insertGetId([
            'customer_id' => $booking->customer_id,
            'project_id' => $booking->project_id,
            'plot_id' => $booking->plot_id,
            'date' => $date, 'transaction_type' => 'Bo',
            'amount_in' => $total, 'amount_out' => '0.00', 'is_active' => 1,
        ]);
        $voucherId = DB::table('journal_vouchers')->insertGetId([
            'project_id' => $booking->project_id, 'type' => 'SV',
            'reference' => 'BOOKING-'.$booking->id, 'date' => $date,
            'total_debit' => $total, 'total_credit' => $total,
        ]);
        foreach (['debit', 'credit'] as $side) {
            $in = $side === 'debit';
            $detailId = DB::table('journal_voucher_details')->insertGetId([
                'journal_voucher_id' => $voucherId,
                'debit' => $in ? $total : '0.00',
                'credit' => $in ? '0.00' : $total,
            ]);
            DB::table('ledgers')->insert([
                'type' => 'SV', 'type_id' => $voucherId,
                'journal_voucher_detail_id' => $detailId,
                'customer_ledger_id' => $boId, 'date' => $date,
                'amount_in' => $in ? $total : '0.00',
                'amount_out' => $in ? '0.00' : $total,
                'is_active' => 1,
            ]);
        }
    }

    private function assertOriginalSaleMatches(Booking $booking, string $total, string $date): void
    {
        $voucher = DB::table('journal_vouchers')
            ->where('project_id', $booking->project_id)->where('type', 'SV')
            ->where('reference', 'BOOKING-'.$booking->id)->sole();
        $this->assertSame($date, $voucher->date);
        $this->assertSame(0, bccomp((string) $voucher->total_debit, $total, 2));
        $this->assertSame(0, bccomp((string) $voucher->total_credit, $total, 2));
        $details = DB::table('journal_voucher_details')->where('journal_voucher_id', $voucher->id)->get();
        $this->assertCount(2, $details);
        $this->assertSame(0, bccomp((string) $details->sum('debit'), $total, 2));
        $this->assertSame(0, bccomp((string) $details->sum('credit'), $total, 2));
        $legs = DB::table('ledgers')->where('type', 'SV')->where('type_id', $voucher->id)->get();
        $this->assertCount(2, $legs);
        $this->assertSame(0, bccomp((string) $legs->sum('amount_in'), $total, 2));
        $this->assertSame(0, bccomp((string) $legs->sum('amount_out'), $total, 2));
        foreach ($legs as $leg) $this->assertSame($date, $leg->date);
        $bo = DB::table('customer_ledger')->where('id', $legs->first()->customer_ledger_id)->sole();
        $this->assertSame($date, $bo->date);
        $this->assertSame(0, bccomp((string) $bo->amount_in, $total, 2));
    }

    private function receipt(Booking $booking, string $amount, int $paymentType, $status): int
    {
        $id = DB::table('customer_ledger')->insertGetId([
            'customer_id' => $booking->customer_id, 'project_id' => $booking->project_id,
            'plot_id' => $booking->plot_id, 'date' => '2026-09-09', 'transaction_type' => 'PPR',
            'payment_type' => $paymentType, 'passing_status' => $status,
            'amount_in' => 0, 'amount_out' => $amount, 'is_active' => 1,
        ]);
        DB::table('booking_vouchers')->insert([
            'booking_id' => $booking->id, 'customer_ledger_id' => $id,
            'project_id' => $booking->project_id, 'customer_id' => $booking->customer_id,
            'plot_id' => $booking->plot_id, 'voucher_series' => 'PPR', 'amount' => $amount,
        ]);
        return $id;
    }

    private function callEditController(int $bookingId, int $selectedProjectId): View
    {
        $request = Request::create('/admin/booking/' . $bookingId . '/edit', 'GET');
        $request->cookies->set('selected_action', (string) $selectedProjectId);
        $this->app->instance('request', $request);
        auth()->setUser($this->user);

        return app(BookingController::class)->editBooking($bookingId);
    }

    private function createBooking(array $overrides = []): Booking
    {
        $customerId = DB::table('leads')->insertGetId([
            'first_name' => 'Customer With A Very Long',
            'last_name' => 'Display Name',
        ]);
        $plotId = DB::table('plots')->insertGetId([
            'name' => 'R-1001',
            'unit' => 'Marla',
        ]);
        $brokerId = $this->createBroker('Example Broker', (int) ($overrides['project_id'] ?? $this->projectId));

        return Booking::create(array_merge([
            'project_id' => $this->projectId,
            'customer_id' => $customerId,
            'plot_id' => $plotId,
            'plot_type' => 1,
            'plot_size' => '10',
            'plot_rate' => 500000,
            'is_corner' => 1,
            'is_park' => 1,
            'park_facing' => 100000,
            'carner_price' => 75000,
            'dicount_value' => 25000,
            'total_price' => 5150000,
            'broker_id' => $brokerId,
            'booking_date' => '2026-09-08 00:00:00',
            'status' => 'active',
            'user_id' => $this->user->id,
            'cancel_status' => '0',
        ], $overrides));
    }

    private function createBroker(string $name, int $projectId): int
    {
        $brokerId = DB::table('subhead_accountings')->insertGetId(['name' => $name]);
        $mappingId=DB::table('project_head_subheads')->insertGetId([
            'project_id' => $projectId,
            'head_accounting_id' => 6,
            'subhead_accounting_id' => $brokerId,
        ]);
        DB::table('dealers')->insert(['project_id'=>$projectId,'project_head_subhead_id'=>$mappingId,'is_active'=>1]);
        return $brokerId;
    }

    private function authorizeUpdate(): void
    {
        $permission = Permission::create(['name' => 'update booking', 'guard_name' => 'web']);
        $this->user->givePermissionTo($permission);
    }

    private function updatePayload(Booking $booking, array $overrides = []): array
    {
        $payload = collect(['project_id', 'customer_id', 'plot_id', 'plot_type', 'plot_size', 'status', 'plot_rate', 'is_park', 'park_facing', 'is_corner', 'carner_price', 'dicount_value'])
            ->mapWithKeys(fn ($field) => [$field => (string) $booking->{$field}])
            ->all();
        foreach (['plot_rate', 'is_park', 'park_facing', 'is_corner', 'carner_price', 'dicount_value', 'total_price'] as $field) {
            $payload['expected_' . $field] = (string) $booking->{$field};
        }
        $payload['booking_date'] = \Carbon\Carbon::parse($booking->booking_date)->format('Y-m-d H:i:s');
        $payload['expected_booking_date'] = \Carbon\Carbon::parse($booking->booking_date)->format('Y-m-d H:i:s');
        $payload['expected_status'] = (string) $booking->status;
        $payload['expected_updated_at'] = $booking->updated_at?->format('Y-m-d H:i:s.u');
        $payload['expected_broker_id'] = $booking->broker_id;
        $payload['broker_id'] = $booking->broker_id;
        return array_merge($payload, $overrides);
    }

    private function protectedTables(): array
    {
        return ['customer_ledger', 'journal_vouchers', 'journal_voucher_details', 'ledgers', 'project_head_subheads', 'booking_details', 'booking_vouchers'];
    }

    private function snapshot(array $tables): array
    {
        return collect($tables)->mapWithKeys(fn ($table) => [$table => DB::table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all()])->all();
    }

    private function createSchema(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->string('name')->nullable();
            $table->string('type')->nullable();
            $table->string('ext')->nullable();
            $table->string('category')->nullable();
            $table->timestamps();
        });
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->integer('status_id')->nullable();
            $table->string('avatar')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->string('project');
            $table->json('financial_account_mappings')->nullable();
        });
        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
        });
        Schema::create('plots', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('unit')->nullable();
        });
        Schema::create('head_accountings', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->boolean('is_active')->default(true);
        });
        Schema::create('subhead_accountings', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->boolean('is_active')->default(true);
        });
        Schema::create('project_head_subheads', function (Blueprint $table) {
            $table->id();
            $table->integer('project_id');
            $table->integer('head_accounting_id');
            $table->integer('subhead_accounting_id');
            $table->integer('plot_id')->nullable();
            $table->integer('customer_id')->nullable();
        });
        Schema::create('dealers', function(Blueprint $table){ $table->id();$table->integer('project_id');$table->integer('project_head_subhead_id');$table->boolean('is_active')->default(true); });
        Schema::create('booking_edit_audits', function (Blueprint $table) {
            $table->id();
            $table->integer('booking_id');
            $table->integer('project_id');
            $table->integer('user_id')->nullable();
            $table->string('operation');
            $table->text('reason')->nullable();
            $table->json('old_values');
            $table->json('new_values');
            $table->decimal('old_total', 10, 2)->nullable();
            $table->decimal('new_total', 10, 2)->nullable();
            $table->decimal('delta', 10, 2)->nullable();
            $table->decimal('old_accounting_principal', 10, 2)->nullable();
            $table->decimal('delta_from_accounting', 10, 2)->nullable();
            $table->integer('journal_voucher_id')->nullable();
            $table->string('request_key')->nullable();
            $table->timestamps();
        });
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->integer('project_id');
            $table->integer('customer_id');
            $table->integer('plot_id');
            $table->integer('plot_type');
            $table->string('plot_size');
            $table->decimal('plot_rate', 12, 2);
            $table->integer('is_corner')->default(0);
            $table->integer('is_park')->default(0);
            $table->decimal('park_facing', 12, 2);
            $table->decimal('carner_price', 12, 2);
            $table->decimal('dicount_value', 12, 2);
            $table->decimal('total_price', 12, 2);
            $table->integer('broker_id')->nullable();
            $table->timestamp('booking_date');
            $table->string('status');
            $table->integer('user_id');
            $table->string('cancel_status')->default('0');
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
            $table->unique(['name', 'guard_name']);
        });
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
        });
        Schema::create('model_has_permissions', function (Blueprint $table) {
            $table->softDeletes();
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });
        Schema::create('model_has_roles', function (Blueprint $table) {
            $table->softDeletes();
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });
        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->softDeletes();
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
        });

        Schema::create('journal_vouchers', function(Blueprint $t){$t->id();$t->date('date')->nullable();$t->string('voucher_number')->nullable();$t->string('type')->nullable();$t->string('reference')->nullable();$t->integer('project_id')->nullable();$t->decimal('total_debit',15,2)->default(0);$t->decimal('total_credit',15,2)->default(0);$t->string('status')->nullable();$t->timestamps();$t->softDeletes();});
        Schema::create('journal_voucher_details', function(Blueprint $t){$t->id();$t->integer('journal_voucher_id')->nullable();$t->integer('account_id')->nullable();$t->decimal('debit',15,2)->default(0);$t->decimal('credit',15,2)->default(0);$t->string('description')->nullable();$t->timestamps();$t->softDeletes();});
        Schema::create('customer_ledger', function(Blueprint $t){
            $t->id();
            foreach (['customer_id', 'project_id', 'plot_id', 'type_id', 'bank_id'] as $field) $t->unsignedBigInteger($field)->nullable();
            foreach (['reference', 't_number', 'transaction_type', 'description', 'delete_reason'] as $field) $t->string($field)->nullable();
            $t->unsignedTinyInteger('payment_type')->nullable();
            $t->unsignedTinyInteger('passing_status')->nullable();
            $t->date('passing_date')->nullable();
            $t->json('check_history')->nullable();
            $t->date('date')->nullable();
            $t->decimal('amount_in',15,2)->default(0);
            $t->decimal('amount_out',15,2)->default(0);
            $t->boolean('is_active')->default(true);
            $t->boolean('is_approve')->default(false);
            $t->text('note')->nullable();
            $t->date('bank_post_at')->nullable();
            $t->timestamps();
        });
        Schema::create('ledgers', function(Blueprint $t){$t->id();$t->date('date')->nullable();$t->boolean('is_active')->default(true);$t->integer('journal_voucher_detail_id')->nullable();$t->timestamps();$t->string('type')->nullable();$t->integer('type_id')->nullable();$t->integer('project_head_subheads_id')->nullable();$t->integer('customer_ledger_id')->nullable();$t->string('reference')->nullable();$t->decimal('amount_in',15,2)->default(0);$t->decimal('amount_out',15,2)->default(0);$t->string('detail')->nullable();});
        Schema::create('booking_details', function(Blueprint $t){$t->id();$t->integer('booking_id')->nullable();$t->string('installment_details')->nullable();$t->decimal('amount',12,2)->nullable();$t->date('due_date')->nullable();$t->timestamps();$t->softDeletes();});
        Schema::create('booking_vouchers', function(Blueprint $t){
            $t->id();
            foreach (['booking_id', 'customer_ledger_id', 'ledger_id', 'project_id', 'customer_id', 'plot_id', 'bank_id', 'create_by', 'update_by'] as $field) $t->unsignedBigInteger($field)->nullable();
            $t->string('voucher_series')->nullable();
            $t->unsignedInteger('voucher_number')->nullable();
            $t->unsignedTinyInteger('payment_type')->nullable();
            $t->decimal('amount',12,2)->default(0);
            $t->date('receipt_date')->nullable();
            $t->text('description')->nullable();
            $t->string('t_number')->nullable();
            $t->date('passing_date')->nullable();
            $t->boolean('is_active')->default(true);
            $t->boolean('is_approve')->default(false);
            $t->timestamps();
        });
    }
}
