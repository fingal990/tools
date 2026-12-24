<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\AddressRequest;
use App\Models\Address;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AddressController extends Controller
{
    public function index(Request $request): View
    {
        return view('account.addresses.index', [
            'addresses' => $request->user()->addresses,
        ]);
    }

    public function create(): View
    {
        return view('account.addresses.form', [
            'address' => new Address(['country_code' => 'US']),
        ]);
    }

    public function store(AddressRequest $request): RedirectResponse
    {
        $user = $request->user();

        DB::transaction(function () use ($request, $user): void {
            $address = $user->addresses()->create($request->safe()->except('is_default'));

            // The first address is always the default.
            if ($request->boolean('is_default') || $user->addresses()->count() === 1) {
                $this->makeDefault($user, $address);
            }
        });

        return redirect()->route('account.addresses.index')->with('status', 'Address added.');
    }

    public function edit(Request $request, int $address): View
    {
        return view('account.addresses.form', [
            'address' => $this->find($request->user(), $address),
        ]);
    }

    public function update(AddressRequest $request, int $address): RedirectResponse
    {
        $user = $request->user();
        $record = $this->find($user, $address);

        DB::transaction(function () use ($request, $user, $record): void {
            $record->update($request->safe()->except('is_default'));

            if ($request->boolean('is_default')) {
                $this->makeDefault($user, $record);
            }
        });

        return redirect()->route('account.addresses.index')->with('status', 'Address updated.');
    }

    public function setDefault(Request $request, int $address): RedirectResponse
    {
        $user = $request->user();

        DB::transaction(fn () => $this->makeDefault($user, $this->find($user, $address)));

        return back()->with('status', 'Default address changed.');
    }

    public function destroy(Request $request, int $address): RedirectResponse
    {
        $user = $request->user();
        $record = $this->find($user, $address);

        DB::transaction(function () use ($user, $record): void {
            $record->delete();

            if ($record->is_default && ($next = $user->addresses()->first())) {
                $this->makeDefault($user, $next);
            }
        });

        return back()->with('status', 'Address deleted.');
    }

    /**
     * Looks the address up through the customer, so nobody can open someone else's.
     */
    private function find(User $user, int $id): Address
    {
        return $user->addresses()->findOrFail($id);
    }

    private function makeDefault(User $user, Address $address): void
    {
        $user->addresses()->whereKeyNot($address->id)->update(['is_default' => false]);
        $address->update(['is_default' => true]);
    }
}
