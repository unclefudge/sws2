{{-- @formatter:off --}}
@component('mail::message')

<p>Hi {{ $supervisorName ?: 'there' }},</p>

<p>Please review the below list and reply to both Michelle and Kirstie to notify them which QA checklists on the below list you need manually triggered for this project.</p>

<p>Please make sure you list them by name in full.</p>

<h2>Possible QA Checklists for {{ $siteName }}</h2>

@if ($checklists)
<table cellpadding="6" cellspacing="0" border="1">
<thead>
<tr>
<th style="font-size: 15px; line-height: 1.5; text-align: left; vertical-align: top;" scope="col">Date</th>
<th style="font-size: 15px; line-height: 1.5; text-align: left; vertical-align: top;" scope="col">QA Name</th>
<th style="font-size: 15px; line-height: 1.5; text-align: left; vertical-align: top;" scope="col">Trigger(s)</th>
</tr>
</thead>
<tbody>
        @foreach ($checklists as $checklist)
<tr>
<td style="font-size: 15px; line-height: 1.5; text-align: left; vertical-align: top;">{{ $checklist['date'] }}</td>
<td style="font-size: 15px; line-height: 1.5; text-align: left; vertical-align: top;">{{ $checklist['name'] }}</td>
<td style="font-size: 15px; line-height: 1.5; text-align: left; vertical-align: top;">{{ $checklist['task'] }}</td>
</tr>
        @endforeach
</tbody>
</table>
@else
<p>There are no upcoming QA checklists for this project.</p>
@endif

@endcomponent
