{{-- Save icon (download the run's file) and reload icon (rerun it) for one report run in a table --}}
@include('backend.partials.report-actions', ['size' => 'row', 'downloadLabel' => 'Download '.$run->formatLabel(),
    'download' => $run->file && (! \App\Support\ExportApproval::blocked($run) || \App\Support\ExportApproval::exempt(auth()->user())) ? route('walker.runs.download', $run) : null,
    'rerun' => config('walker.reports.'.$run->report) ? route('walker.runs.rerun', $run) : null,
    'why' => $run->approval === 'waiting' ? 'waiting for a Lead to approve' : (in_array($run->state(), ['queued', 'running'], true) ? 'still running' : ($run->state() === 'done' ? 'no rows to save' : 'the run did not finish'))])
