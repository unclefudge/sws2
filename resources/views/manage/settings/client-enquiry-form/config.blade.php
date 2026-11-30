@extends('layout')

@section('breadcrumbs')
    <ul class="page-breadcrumb breadcrumb">
        <li><a href="/">Home</a><i class="fa fa-circle"></i></li>
        <li><a href="/settings">Settings</a><i class="fa fa-circle"></i></li>
        <li><a href="/settings/client-enquiry-form">Client Enquiry Form Submissions</a><i class="fa fa-circle"></i></li>
        <li><span>Enquiry Form Message Config</span></li>
    </ul>
@stop

@section('content')
    <div class="page-content-inner">
        <div class="row">
            <div class="col-md-12">
                <div class="portlet light bordered">
                    <div class="portlet-title">
                        <div class="caption">
                            <span class="caption-subject font-green-haze bold uppercase">Enquiry Form Success Messages</span>
                        </div>
                    </div>
                    <div class="portlet-body form">
                        <form method="POST" action="/settings/client-enquiry-form/config" class="horizontal-form">
                            @csrf
                            @include('form-error')

                            @if (session('success'))
                                <div class="alert alert-success">{{ session('success') }}</div>
                            @endif

                            <div class="form-body">
                                <p>Set the usual message for each form. You can also schedule a temporary message. It will appear from the start date and switch back to the standard message at the return date. Schedule times use the application timezone ({{ config('app.timezone') }}).</p>

                                @foreach ($formOptions as $formKey => $formLabel)
                                    @php($setting = $settings[$formKey])
                                    <div class="panel panel-default">
                                        <div class="panel-body">
                                            <h3 class="font-green-haze">{{ $formLabel }}</h3>
                                            <div class="form-group">
                                                <label for="{{ $formKey }}-standard">Standard success message</label>
                                                <textarea id="{{ $formKey }}-standard" name="forms[{{ $formKey }}][standard_message]" class="form-control" rows="3" maxlength="4000" required>{{ old("forms.$formKey.standard_message", $setting->standard_message) }}</textarea>
                                            </div>

                                            <div class="form-group">
                                                <label for="{{ $formKey }}-temporary">Temporary success message</label>
                                                <textarea id="{{ $formKey }}-temporary" name="forms[{{ $formKey }}][temporary_message]" class="form-control" rows="3" maxlength="4000">{{ old("forms.$formKey.temporary_message", $setting->temporary_message) }}</textarea>
                                                <span class="help-block">Leave this and both dates empty when no temporary message is needed.</span>
                                            </div>

                                            <div class="row">
                                                <div class="col-md-6">
                                                    <div class="form-group">
                                                        <label for="{{ $formKey }}-start">Show temporary message from</label>
                                                        <input id="{{ $formKey }}-start" type="datetime-local" name="forms[{{ $formKey }}][temporary_start_at]" class="form-control"
                                                               value="{{ old("forms.$formKey.temporary_start_at", $setting->temporary_start_at ? $setting->temporary_start_at->format('Y-m-d\\TH:i') : '') }}">
                                                    </div>
                                                </div>
                                                <div class="col-md-6">
                                                    <div class="form-group">
                                                        <label for="{{ $formKey }}-end">Return to standard message at</label>
                                                        <input id="{{ $formKey }}-end" type="datetime-local" name="forms[{{ $formKey }}][temporary_end_at]" class="form-control"
                                                               value="{{ old("forms.$formKey.temporary_end_at", $setting->temporary_end_at ? $setting->temporary_end_at->format('Y-m-d\\TH:i') : '') }}">
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                @endforeach

                                <div class="form-actions right">
                                    <a href="/settings/client-enquiry-form" class="btn default">Back</a>
                                    <button type="submit" class="btn green">Save Messages</button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
@stop
