<?php

namespace App\Http\Controllers;

use App\Exports\TableExport;
use App\Services\Importer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;

class ImportController extends Controller
{
    public function index(Request $request)
    {
        return view('imports.index', ['types' => $this->types($request), 'batches' => $this->batches($request)->latest('b.id')->paginate(15)]);
    }

    public function template(Request $request, string $type)
    {
        abort_unless(in_array($type, $this->types($request), true), 403);
        $columns = Importer::columns($type, $request->user());
        $help = array_map(fn ($name, $c) => [$name, __("ui.fields.$name"), $c[0] === 'required' ? __('ui.required') : $c[0], $c[1] ?? null], array_keys($columns), $columns);

        return Excel::download(new TableExport([
            ['title' => $type, 'head' => array_keys($columns), 'rows' => []],
            ['title' => __('ui.instructions'), 'head' => [__('ui.column'), __('ui.fields.description'), __('ui.required'), __('ui.allowed')], 'rows' => $help],
        ]), "fieldcare-template-$type.xlsx");
    }

    public function store(Request $request, Importer $importer)
    {
        $request->validate(['import_type' => ['required', Rule::in($this->types($request))], 'import_file' => ['required', 'file', 'mimes:xlsx,csv,txt', 'max:5120']]);
        $file = $request->file('import_file');

        return redirect()->route('imports.show', $importer->check($request->input('import_type'), $file->getRealPath(), $file->getClientOriginalName(), $request->user()));
    }

    public function show(Request $request, int $batch, Importer $importer)
    {
        $row = $this->batch($request, $batch);
        $errors = DB::table('import_errors')->where('import_batch_id', $batch)->orderBy('row_number')->orderBy('id');
        $rejected = (clone $errors)->pluck('row_number')->flip();

        return view('imports.show', [
            'batch' => $row, 'rejects' => $errors->paginate(50), 'valid' => $row->total_rows - $row->failed_rows - $row->duplicate_rows,
            'sample' => $row->status === 'preview' ? collect($importer->rows($batch))->diffKeys($rejected)->take(5) : collect(),
        ]);
    }

    public function confirm(Request $request, int $batch, Importer $importer)
    {
        abort_unless($this->batch($request, $batch)->user_id === $request->user()->id, 403);
        $saved = $importer->confirm($batch, $request->user());

        return redirect()->route('imports.show', $batch)->with('success', __('ui.import_done', ['n' => $saved]));
    }

    public function discard(Request $request, int $batch, Importer $importer)
    {
        abort_unless($this->batch($request, $batch)->user_id === $request->user()->id, 403);
        $importer->discard($batch);

        return redirect()->route('imports')->with('success', __('ui.import_discarded'));
    }

    /** The rejected rows with their problems, ready to be corrected and uploaded again. */
    public function rejected(Request $request, int $batch)
    {
        $row = $this->batch($request, $batch);
        $rows = DB::table('import_errors')->where('import_batch_id', $batch)->orderBy('row_number')->orderBy('id')->get()->groupBy('row_number')->map(fn ($g) => [...array_values(json_decode($g[0]->row_data, true)), $g->map(fn ($e) => trim("$e->column: ".json_decode($e->message_params)->text, ': '))->join(' | ')]);
        abort_if($rows->isEmpty(), 404);
        $first = DB::table('import_errors')->where('import_batch_id', $batch)->value('row_data');

        return Excel::download(new TableExport([['title' => $row->type, 'head' => [...array_keys(json_decode($first, true)), 'errors'], 'rows' => $rows->values()]]), "fieldcare-rejected-$batch.xlsx");
    }

    private function types(Request $request): array
    {
        $needs = ['patients' => 'patients.manage', 'visits' => 'visits.manage', 'laboratory' => 'laboratory.manage'];

        return $request->user()->facilityLimit() === 0 ? [] : array_keys(array_filter($needs, fn ($p) => $request->user()->can($p)));
    }

    /** People see their own imports; the administrator sees all of them. */
    private function batches(Request $request)
    {
        return DB::table('import_batches as b')->join('users as u', 'u.id', '=', 'b.user_id')->select('b.*', 'u.name as user_name')->when(! $request->user()->can('users.manage'), fn ($q) => $q->where('b.user_id', $request->user()->id));
    }

    private function batch(Request $request, int $id): object
    {
        return $this->batches($request)->where('b.id', $id)->first() ?? abort(404);
    }
}
