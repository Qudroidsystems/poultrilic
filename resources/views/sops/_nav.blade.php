<div class="mb-3 d-flex flex-wrap gap-1">
    <a href="{{ route('sops.index') }}" class="btn btn-sm {{ request()->routeIs('sops.index') ? 'btn-primary' : 'btn-light' }}">Procedures</a>
    <a href="{{ route('sops.matrix') }}" class="btn btn-sm {{ request()->routeIs('sops.matrix') ? 'btn-primary' : 'btn-light' }}">Training matrix</a>
    <a href="{{ route('staff.index') }}" class="btn btn-sm {{ request()->routeIs('staff.index') ? 'btn-primary' : 'btn-light' }}">Staff list</a>
</div>
