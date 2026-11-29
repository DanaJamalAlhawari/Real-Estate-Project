@extends('layouts.app')

@section('title', __('Commissions'))
@section('roleStyle', 'admin')

@section('content')
@include('partials.admin-topbar')
<div class="app-shell">
@include('partials.admin-sidebar')
<main class="app-main">
    <h1>{{ __('Commission management') }}</h1>
    <p class="text-muted">{{ __('Review commissions from successful payments.') }}</p>

    @if (session('success'))
        <div class="alert alert-success">{{ __(session('success')) }}</div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <div class="commission-layout">
        <section class="commission-panel commission-owners" aria-labelledby="owners-heading">
            <div class="commission-panel-heading">
                <div>
                    <span class="commission-eyebrow">{{ __('Step 1') }}</span>
                    <h2 id="owners-heading">{{ __('Find an owner') }}</h2>
                    <p>{{ __('Search by name, agency, or email.') }}</p>
                </div>
                <span class="commission-count">{{ $owners->total() }}</span>
            </div>
            <form method="get" action="{{ route('admin.commissions') }}" class="commission-search" role="search">
                <label class="visually-hidden" for="owner-search">{{ __('Search owners') }}</label>
                <div class="commission-search-field">
                    <i class="bi bi-search" aria-hidden="true"></i>
                    <input id="owner-search" name="q" type="search" value="{{ $search }}" placeholder="{{ __('Search owners') }}" maxlength="255">
                </div>
                <button class="btn btn-primary" type="submit">{{ __('Search') }}</button>
            </form>
            @if ($search !== '')
                <a class="commission-clear" href="{{ route('admin.commissions') }}">{{ __('Clear search') }}</a>
            @endif
            <div class="commission-owner-list">
                @forelse ($owners as $owner)
                    <a class="commission-owner {{ $selectedOwner?->id === $owner->id ? 'is-selected' : '' }}"
                       href="{{ route('admin.commissions', ['owner' => $owner->id] + request()->only(['q', 'owners_page', 'commissions_page'])) }}#owner-properties"
                       @if ($selectedOwner?->id === $owner->id) aria-current="true" @endif>
                        <span class="commission-owner-avatar">{{ $owner->display_initial }}</span>
                        <span class="commission-owner-meta">
                            <strong>{{ $owner->display_name }}</strong>
                            <small>{{ $owner->email }}</small>
                            <span>{{ trans_choice(':count property|:count properties', $owner->properties_count, ['count' => $owner->properties_count]) }}</span>
                        </span>
                        <i class="bi bi-chevron-right" aria-hidden="true"></i>
                    </a>
                @empty
                    <p class="commission-empty">{{ __('No owners match your search.') }}</p>
                @endforelse
            </div>
            <x-pagination :items="$owners" />
        </section>

        <section class="commission-panel commission-properties" id="owner-properties" aria-labelledby="properties-heading">
            <div class="commission-panel-heading">
                <div>
                    <span class="commission-eyebrow">{{ __('Step 2') }}</span>
                    <h2 id="properties-heading">{{ __('Property commissions') }}</h2>
                    @if ($selectedOwner)
                        <p>{{ __('Properties owned by :owner', ['owner' => $selectedOwner->display_name]) }}</p>
                        <small class="text-muted">{{ $selectedOwner->email }}</small>
                    @else
                        <p>{{ __('Choose an owner to view and edit their property rates.') }}</p>
                    @endif
                </div>
                @if ($selectedOwner)
                    <span class="commission-count">{{ $properties->total() }}</span>
                @endif
            </div>
            @if ($selectedOwner)
                <p class="commission-note"><i class="bi bi-info-circle" aria-hidden="true"></i> {{ __('Changes apply to future bookings; existing booking rates stay unchanged.') }}</p>
                <div class="commission-property-list">
                    @forelse ($properties as $property)
                        <form method="post" action="{{ route('admin.commissions.properties.update', $property) }}" class="commission-property">
                            @csrf @method('PUT')
                            <div class="commission-property-info">
                                <span class="commission-property-icon"><i class="bi bi-house-door" aria-hidden="true"></i></span>
                                <div>
                                    <strong>{{ $property->localized('title') }}</strong>
                                    <small>{{ __(\Illuminate\Support\Str::headline($property->category)) }} · {{ $property->localized('city') }}</small>
                                </div>
                            </div>
                            <div class="commission-rate">
                                <label for="rate-{{ $property->id }}">{{ __('Commission rate (%)') }}</label>
                                <div class="commission-rate-controls">
                                    <input class="form-control" id="rate-{{ $property->id }}" name="percentage" type="number" min="0" max="100" step="0.01" value="{{ $property->approved_commission_rate ?? $categoryRates->get($property->category) ?? config('commissions.category_rates.'.$property->category) }}" placeholder="{{ __('Set a rate') }}" required>
                                    <button class="btn btn-primary" type="submit">{{ __('Save') }}</button>
                                </div>
                                @if ($property->approved_commission_rate === null)
                                    <small class="text-muted">{{ __('Suggested rate based on property type. Save to apply it.') }}</small>
                                @endif
                            </div>
                        </form>
                    @empty
                        <p class="commission-empty">{{ __('This owner has no properties yet.') }}</p>
                    @endforelse
                </div>
                <x-pagination :items="$properties" />
            @else
                <div class="commission-select-empty">
                    <span><i class="bi bi-house-door" aria-hidden="true"></i></span>
                    <strong>{{ __('Select an owner') }}</strong>
                    <p>{{ __('Their properties and commission rates will appear here.') }}</p>
                </div>
            @endif
        </section>
    </div>

    <h2 class="h4 mt-4">{{ __('Commission records') }}</h2>
    @if ($commissions->isEmpty())
        <p class="alert alert-info">{{ __('No commissions have been created yet.') }}</p>
    @else
        <div class="table-responsive">
            <table class="table table-striped">
                <thead><tr><th>{{ __('Payment') }}</th><th>{{ __('Payment status') }}</th><th>{{ __('Agent') }}</th><th>{{ __('Rate') }}</th><th>{{ __('Commission') }}</th><th>{{ __('Agent net') }}</th></tr></thead>
                <tbody>
                    @foreach ($commissions as $commission)
                        <tr>
                            <td>{{ $commission->payment_id ?? __('Older record') }}</td>
                            <td>
                                {{ $commission->payment ? __(\Illuminate\Support\Str::headline($commission->payment->status)) : __('Older record') }}
                                @if (str_starts_with($commission->payment?->transaction_id ?? '', 'mock-'))
                                    <span class="badge text-bg-secondary">{{ __('Mock') }}</span>
                                @endif
                            </td>
                            <td>{{ $commission->agent?->email ?? '—' }}</td>
                            <td>{{ $commission->commission_rate }}%</td>
                            <td>{{ number_format((float) $commission->commission_amount, 2) }}</td>
                            <td>{{ $commission->agent_net_amount === null ? '—' : number_format((float) $commission->agent_net_amount, 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <x-pagination :items="$commissions" />
    @endif
</main>
</div>
@endsection
