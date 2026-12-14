@extends('layout')

@section('breadcrumbs')
    <ul class="page-breadcrumb breadcrumb">
        <li><a href="/">Home</a><i class="fa fa-circle"></i></li>
        @if (Auth::user()->hasAnyPermissionType('site'))
            <li><a href="/site">Sites</a><i class="fa fa-circle"></i></li>
        @endif
        @if (Auth::user()->hasAnyPermissionType('site.export'))
            <li><a href="/site/export">Export</a><i class="fa fa-circle"></i></li>
        @endif
        <li><span>Quality Assurance</span></li>
    </ul>
@stop

@section('content')
    @php
        $company = Auth::user()->company;
        $activeSites = $company->sitesQaSelect('1');
        $activeSiteOptions = count($activeSites) > 1 ? ['' => 'Select Site'] + $activeSites : $activeSites;
        $allSites = $activeSites + $company->sitesQaSelect('0') + $company->sitesQaSelect('2');
        asort($allSites);

        $allSiteOptions = [];
        foreach ($allSites as $id => $name) {
            $allSiteOptions[] = ['id' => (string) $id, 'name' => $name];
        }
    @endphp

    <div class="page-content-inner">
        <div class="row">
            <div class="col-md-12">
                <div class="portlet light ">
                    <div class="portlet-title">
                        <div class="caption font-dark">
                            <i class="icon-layers"></i>
                            <span class="caption-subject bold uppercase font-green-haze"> Quality Assurance Report</span>
                        </div>
                    </div>
                    <div class="portlet-body form">
                        <form method="POST" action="{{ action([App\Http\Controllers\Site\SiteQaController::class, 'qaPDF']) }}" class="horizontal-form">
                            @csrf
                            <div class="row">
                                <div class="col-md-3"><h4>QA Report by Site</h4></div>
                                <div class="col-md-3">
                                    <x-form.select name="site_id" :options="$activeSiteOptions" id="site_id" plugin="select2" style="width:100%" placeholder="Select site"/>
                                    <div class="checkbox">
                                        <label>
                                            <input type="checkbox" id="include_completed">
                                            Include completed and maintenance sites
                                        </label>
                                    </div>
                                </div>
                                <div class="col-md-2">
                                    <button type="submit" class="btn green" name="export_site" value="true"> Generate PDF</button>
                                </div>
                            </div>

                            <div class="form-actions right">
                                <a href="/site/export" class="btn default"> Back</a>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
@stop


@section('page-level-plugins-head')
    <link href="/assets/global/plugins/select2/css/select2.min.css" rel="stylesheet" type="text/css"/>
    <link href="/assets/global/plugins/select2/css/select2-bootstrap.min.css" rel="stylesheet" type="text/css"/>
@stop

@section('page-level-plugins')
    <script src="/assets/global/plugins/select2/js/select2.full.min.js" type="text/javascript"></script>
@stop

@section('page-level-scripts')
    {{-- Metronic + custom Page Scripts --}}
    <script src="/assets/pages/scripts/components-bootstrap-select.min.js" type="text/javascript"></script>
    <script>
        $(document).ready(function () {
            const $siteSelect = $('#site_id');
            const $includeCompleted = $('#include_completed');
            const $activeOptions = $siteSelect.children().clone();
            const allSiteOptions = {{ Illuminate\Support\Js::from($allSiteOptions) }};

            $siteSelect.select2({
                placeholder: 'Select site',
            });

            function updateSiteOptions() {
                const selectedSite = $siteSelect.val();

                if ($includeCompleted.prop('checked')) {
                    $siteSelect.empty().append(new Option('', ''));
                    allSiteOptions.forEach(function (site) {
                        $siteSelect.append(new Option(site.name, site.id));
                    });
                } else {
                    $siteSelect.empty().append($activeOptions.clone());
                }

                $siteSelect.val(selectedSite || '').trigger('change');
            }

            $includeCompleted.on('change', updateSiteOptions);

            if ($includeCompleted.prop('checked')) {
                updateSiteOptions();
            }
        });
    </script>
@stop
