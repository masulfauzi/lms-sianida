<?php

namespace App\Http\Modules\Periode\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Modules\Periode\Models\TahunAjaran;
use App\Http\Modules\Periode\Requests\TahunAjaranRequest;
use App\Http\Modules\Periode\Services\TahunAjaranService;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class TahunAjaranController extends Controller
{
    public function __construct(protected TahunAjaranService $service) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', TahunAjaran::class);

        /** @var User $actor */
        $actor = $request->user();
        $status = $request->string('status')->toString() === 'deleted' ? 'deleted' : null;

        if ($status === 'deleted') {
            Gate::authorize('viewTrashed', TahunAjaran::class);
        }

        $items = $this->service
            ->paginate(trashed: $status === 'deleted')
            ->through(fn (TahunAjaran $tahunAjaran) => [
                'id' => $tahunAjaran->id,
                'nama' => $tahunAjaran->nama,
                'mulai' => $tahunAjaran->mulai->toDateString(),
                'selesai' => $tahunAjaran->selesai->toDateString(),
                'is_default' => $tahunAjaran->is_default,
                'deleted_at' => $tahunAjaran->deleted_at?->toIso8601String(),
                'can' => [
                    'update' => $actor->can('update', $tahunAjaran),
                    'setDefault' => ! $tahunAjaran->is_default && $actor->can('setDefault', $tahunAjaran),
                    // Default tidak bisa dihapus (server juga menolak lewat TahunAjaranService).
                    'delete' => ! $tahunAjaran->is_default && $actor->can('delete', $tahunAjaran),
                    'restore' => $actor->can('restore', $tahunAjaran),
                ],
            ]);

        return Inertia::render('Periode::Index', [
            'items' => $items,
            'filters' => ['status' => $status],
            'can' => [
                'create' => $actor->can('create', TahunAjaran::class),
                'viewTrashed' => $actor->can('viewTrashed', TahunAjaran::class),
            ],
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', TahunAjaran::class);

        return Inertia::render('Periode::Create', [
            'hasDefault' => $this->service->default() !== null,
        ]);
    }

    public function store(TahunAjaranRequest $request): RedirectResponse
    {
        /** @var array{nama: string, mulai: string, selesai: string, is_default?: bool} $data */
        $data = $request->validated();
        $tahunAjaran = $this->service->create($data);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $tahunAjaran->is_default
                ? "Tahun ajaran {$tahunAjaran->nama} ditambahkan sebagai default."
                : "Tahun ajaran {$tahunAjaran->nama} ditambahkan.",
        ]);

        return to_route('periode.index');
    }

    public function edit(TahunAjaran $tahunAjaran): Response
    {
        Gate::authorize('update', $tahunAjaran);

        return Inertia::render('Periode::Edit', [
            'tahunAjaran' => [
                'id' => $tahunAjaran->id,
                'nama' => $tahunAjaran->nama,
                'mulai' => $tahunAjaran->mulai->toDateString(),
                'selesai' => $tahunAjaran->selesai->toDateString(),
                'is_default' => $tahunAjaran->is_default,
            ],
        ]);
    }

    public function update(TahunAjaranRequest $request, TahunAjaran $tahunAjaran): RedirectResponse
    {
        /** @var array{nama: string, mulai: string, selesai: string} $data */
        $data = $request->validated();
        $this->service->update($tahunAjaran, $data);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Tahun ajaran berhasil diperbarui.']);

        return to_route('periode.index');
    }

    public function setDefault(TahunAjaran $tahunAjaran): RedirectResponse
    {
        Gate::authorize('setDefault', $tahunAjaran);

        $this->service->setDefault($tahunAjaran);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Tahun ajaran {$tahunAjaran->nama} sekarang menjadi default."]);

        return back();
    }

    public function destroy(TahunAjaran $tahunAjaran): RedirectResponse
    {
        Gate::authorize('delete', $tahunAjaran);

        $this->service->delete($tahunAjaran);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Tahun ajaran {$tahunAjaran->nama} berhasil dihapus."]);

        return to_route('periode.index');
    }

    public function restore(TahunAjaran $tahunAjaran): RedirectResponse
    {
        Gate::authorize('restore', $tahunAjaran);

        $this->service->restore($tahunAjaran);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Tahun ajaran {$tahunAjaran->nama} berhasil dipulihkan."]);

        return back();
    }
}
