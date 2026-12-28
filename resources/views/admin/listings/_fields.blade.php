@php $plain = request()->routeIs('admin.*') ? null : 'text'; @endphp
{{-- Property fields shared by the admin form and the public form. Needs $p, $categories, $localities, $part. --}}
@php $O = \App\Support\Options::class; @endphp
@if ($part === 'basic')
    <div class="grid gap-4 sm:grid-cols-2">
        <x-field class="sm:col-span-2" name="title" :data-check="$plain" label="Property title" :value="$p->title" required maxlength="160" placeholder="3 BHK apartment near the market" />
        <fieldset class="sm:col-span-2"><legend class="label">This property is for<span class="text-red-600" aria-hidden="true"> *</span></legend><div class="flex flex-wrap gap-2">@foreach ($O::LISTING_TYPES as $k => $l)<label class="flex items-center gap-2 rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold has-checked:border-emerald-600 has-checked:bg-emerald-50 has-checked:text-emerald-800"><input type="radio" class="check" name="listing_type" value="{{ $k }}" x-model="kind" required>{{ $l }}</label>@endforeach</div></fieldset>
        <div><label class="label" for="category_id">Category<span class="text-red-600" aria-hidden="true"> *</span></label><select id="category_id" name="category_id" class="input" x-model="category" required><option value="">Choose</option>@foreach ($O::SEGMENTS as $s => $l)<optgroup label="{{ $l }}">@foreach ($categories->where('segment', $s) as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</optgroup>@endforeach</select>@error('category_id')<p class="mt-1 text-sm font-medium text-red-700">{{ $message }}</p>@enderror</div>
        <x-field name="available_from" label="Available from" type="date" :value="$p->available_from" />
        <x-textarea class="sm:col-span-2" name="description" :data-check="$plain" label="Description" :value="$p->description" rows="5" maxlength="6000" hint="Mention what makes it a good place, nearby landmarks and any terms." />
    </div>
@elseif ($part === 'specs')
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <template x-if="homes.includes(category)"><div class="contents"><x-select name="bhk" label="BHK" :options="collect(range(1, 10))->mapWithKeys(fn ($n) => [$n => $n.' BHK'])" empty="Choose" :value="$p->bhk" /><x-field name="balconies" label="Balconies" type="number" min="0" max="20" :value="$p->balconies" /></div></template>
        <template x-if="!plots.includes(category)"><div class="contents"><x-field name="bathrooms" label="Bathrooms" type="number" min="0" max="20" :value="$p->bathrooms" /><x-field name="floor" :data-check="$plain" label="Floor" :value="$p->floor" placeholder="Ground, 3" /><x-field name="total_floors" label="Total floors" type="number" min="0" max="200" :value="$p->total_floors" /><x-select name="furnishing" label="Furnishing" :options="$O::FURNISHING" empty="Choose" :value="$p->furnishing" /><x-select name="construction_status" label="Construction status" :options="$O::CONSTRUCTION" empty="Choose" :value="$p->construction_status" /><x-field name="age_years" label="Age in years" type="number" min="0" max="200" :value="$p->age_years" /><x-field name="carpet_area" label="Carpet area (sq ft)" type="number" min="1" :value="$p->carpet_area" /></div></template>
        <x-field name="area" label="Built-up or plot area (sq ft)" type="number" min="1" :value="$p->area" /><x-select name="facing" label="Facing" :options="$O::FACING" empty="Choose" :value="$p->facing" /><x-select name="possession" label="Possession" :options="$O::POSSESSION" empty="Choose" :value="$p->possession" /><x-field name="parking" label="Parking spaces" type="number" min="0" max="50" :value="$p->parking" />
    </div>
    <x-choices class="mt-5" name="amenities" label="Amenities" :options="array_combine($O::AMENITIES, $O::AMENITIES)" :values="$p->amenities" />
@elseif ($part === 'location')
    <div class="grid gap-4 sm:grid-cols-2">
        <x-field class="sm:col-span-2" name="address" :data-check="$plain" label="Address" :value="$p->address" required maxlength="400" /><x-select name="locality_id" label="Locality" :options="$localities" empty="Other" :value="$p->locality_id" /><x-field name="city" :data-check="$plain" label="City" :value="$p->city" required /><x-field name="pincode" label="PIN code" inputmode="numeric" pattern="\d{6}" title="6 digits" :value="$p->pincode" /><x-field name="maps_url" label="Google Maps link" type="url" :value="$p->maps_url" hint="In Google Maps choose Share, then Copy link" />
        <div class="grid grid-cols-2 gap-4 sm:col-span-2" x-data="{ note: '' }"><x-field name="lat" label="Latitude" type="number" x-ref="lat" :value="$p->lat" /><x-field name="lng" label="Longitude" type="number" x-ref="lng" :value="$p->lng" />
            <p class="col-span-2 -mt-2 text-xs text-slate-500">Used to show the property on the website map. <button type="button" class="link" @click="navigator.geolocation?.getCurrentPosition((g) => { $refs.lat.value = g.coords.latitude.toFixed(6); $refs.lng.value = g.coords.longitude.toFixed(6); note = '' }, () => note = 'Location is not available on this device.')">Use my current location</button> if you are at the property. <span x-text="note"></span></p></div>
    </div>
@elseif ($part === 'price')
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <template x-if="kind === 'sale'"><x-field name="price" label="Expected selling price" type="number" min="1" prefix="₹" :value="$p->price" required /></template>
        <template x-if="kind !== 'sale'"><div class="contents"><x-field name="monthly_rent" label="Monthly rent" type="number" min="1" prefix="₹" :value="$p->monthly_rent" required /><x-field name="deposit" label="Security deposit" type="number" min="0" prefix="₹" :value="$p->deposit" /></div></template>
        <x-field name="maintenance" label="Monthly maintenance" type="number" min="0" prefix="₹" :value="$p->maintenance" />
        {{ $slot ?? '' }}
    </div>
@elseif ($part === 'media')
    <div class="grid gap-4 sm:grid-cols-2">
        <x-field name="photos[]" label="Photos" type="file" multiple accept="image/jpeg,image/png,image/webp" hint="Up to 20 at a time, 12 MB each. The first photo is the cover." /><x-field name="floor_plans[]" label="Floor plans" type="file" multiple accept="image/jpeg,image/png,image/webp" hint="As pictures" />
        <x-field name="video" label="Video" type="file" accept="video/mp4,video/quicktime,video/webm" hint="Up to 60 MB" /><x-field name="video_url" label="Or a YouTube link" type="url" :value="$p->video_url" />
        <x-field class="sm:col-span-2" name="documents[]" label="Ownership documents" type="file" multiple accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx" hint="Kept private. Never shown on the website." />
    </div>
@endif
