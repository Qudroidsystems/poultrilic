<div class="col-md-4"><input name="name" class="form-control form-control-sm" value="{{ $t?->name }}" placeholder="Name" required></div>
<div class="col-md-3"><select name="stage" class="form-select form-select-sm">@foreach (\App\Models\FeedType::STAGES as $k => $l)<option value="{{ $k }}" @selected(($t?->stage ?? 'layer') === $k)>{{ $l }}</option>@endforeach</select></div>
<div class="col-md-5"><select name="store_item_id" class="form-select form-select-sm"><option value="">Bought as store item… (optional)</option>@foreach ($feedItems as $fi)<option value="{{ $fi->id }}" @selected($t?->store_item_id === $fi->id)>{{ $fi->name }}</option>@endforeach</select></div>
<div class="col-3 col-md-2"><input type="number" step="any" name="target_cp_min" class="form-control form-control-sm" value="{{ $t?->target_cp_min }}" placeholder="CP min %"></div>
<div class="col-3 col-md-2"><input type="number" step="any" name="target_cp_max" class="form-control form-control-sm" value="{{ $t?->target_cp_max }}" placeholder="CP max %"></div>
<div class="col-3 col-md-2"><input type="number" name="target_me_min" class="form-control form-control-sm" value="{{ $t?->target_me_min }}" placeholder="ME min"></div>
<div class="col-3 col-md-2"><input type="number" name="target_me_max" class="form-control form-control-sm" value="{{ $t?->target_me_max }}" placeholder="ME max"></div>
<div class="col-3 col-md-2"><input type="number" step="any" name="target_ca_min" class="form-control form-control-sm" value="{{ $t?->target_ca_min }}" placeholder="Ca min %"></div>
<div class="col-3 col-md-2"><input type="number" step="any" name="target_ca_max" class="form-control form-control-sm" value="{{ $t?->target_ca_max }}" placeholder="Ca max %"></div>
<div class="col-3 col-md-2"><input type="number" step="any" name="target_avp_min" class="form-control form-control-sm" value="{{ $t?->target_avp_min }}" placeholder="avP min %"></div>
<div class="col-3 col-md-2"><input type="number" step="any" name="target_g_bird_day" class="form-control form-control-sm" value="{{ $t?->target_g_bird_day }}" placeholder="g/bird/day"></div>
