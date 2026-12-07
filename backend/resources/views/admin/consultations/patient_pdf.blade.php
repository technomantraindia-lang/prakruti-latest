<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Patient Clinical Intake Form - #{{ $consultation->reference_no }}</title>
    <style>
        body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 11px; color: #1f2937; margin: 20px; line-height: 1.45; }
        .header { border-bottom: 3px solid #2d5a27; padding-bottom: 10px; margin-bottom: 16px; }
        .brand { font-size: 18px; font-weight: bold; color: #193a15; margin: 0; }
        .sub { font-size: 10px; color: #6b7280; margin-top: 2px; }
        .meta-bar { background: #f3f7f2; border: 1px solid #d4e4d1; padding: 8px 12px; margin-bottom: 14px; }
        .section-title { font-size: 12px; font-weight: bold; color: #193a15; background: #eef6ed; padding: 5px 8px; border-left: 4px solid #2d5a27; margin: 14px 0 8px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        th, td { border: 1px solid #d1d5db; padding: 6px 8px; text-align: left; vertical-align: top; }
        th { background: #f8fafc; font-weight: bold; color: #374151; font-size: 10px; }
        .label { color: #6b7280; font-size: 9px; text-transform: uppercase; font-weight: bold; display: block; margin-bottom: 2px; }
        .box { border: 1px solid #d1d5db; background: #fafafa; padding: 8px 10px; margin-bottom: 8px; white-space: pre-wrap; }
        .badge { display: inline-block; padding: 2px 7px; border-radius: 3px; background: #e8f5e9; color: #193a15; font-weight: bold; font-size: 10px; margin-right: 4px; }
        .footer { margin-top: 18px; border-top: 1px solid #d1d5db; padding-top: 8px; font-size: 9px; color: #6b7280; }
    </style>
</head>
<body>
@php
    $intake = $consultation->patient_intake_data ?? [];
    $demo = $intake['demographics'] ?? $intake;
    $goalsData = $intake['goals'] ?? [];
    $problems = $intake['current_situation']['problems'] ?? ($intake['current_situation'] ?? []);
    $meds = $intake['medications']['list'] ?? ($intake['medications'] ?? []);
    $otherTherapy = $intake['medications']['other_therapies'] ?? ($intake['other_therapy'] ?? ($intake['other_therapies'] ?? null));
    $history = $intake['past_history'] ?? $intake;
    $meals = $intake['daily_meal_plan'] ?? ($intake['meal_plan'] ?? []);
    $labFiles = $consultation->lab_reports ?? ($intake['lab_reports'] ?? []);
@endphp

<div class="header">
    <p class="brand">PRAKRUTI LIFESTYLE MEDICINE - PATIENT INTAKE FORM</p>
    <p class="sub">Official Patient Clinical Dossier &bull; Reference #{{ $consultation->reference_no }} &bull; Exported {{ now()->format('d M Y, h:i A') }}</p>
</div>

<div class="meta-bar">
    <strong>Patient:</strong> {{ $consultation->name }} &nbsp;|&nbsp;
    <strong>Assigned Doctor:</strong> {{ $consultation->doctor_display_name }} &nbsp;|&nbsp;
    <strong>Appointment:</strong> {{ $consultation->scheduled_at ? $consultation->scheduled_at->format('d M Y, h:i A') : 'Not scheduled' }} &nbsp;|&nbsp;
    <strong>Fee Paid:</strong> ₹{{ number_format((float) ($consultation->payment_amount ?: 1500), 2) }}
</div>

<div class="section-title">1. Consultation &amp; Patient Demographics</div>
<table>
    <tr>
        <td style="width: 33%;"><span class="label">Full Name</span>{{ $demo['name'] ?? $consultation->name }}</td>
        <td style="width: 33%;"><span class="label">Mobile / WhatsApp</span>{{ $demo['phone'] ?? ($consultation->phone ?: 'N/A') }}</td>
        <td style="width: 34%;"><span class="label">Email Address</span>{{ $demo['email'] ?? ($consultation->email ?: 'N/A') }}</td>
    </tr>
    <tr>
        <td><span class="label">Gender</span>{{ ucfirst($demo['gender'] ?? ($intake['gender'] ?? 'Not specified')) }}</td>
        <td><span class="label">Date of Birth / Age</span>{{ $demo['dob'] ?? ($intake['date_of_birth'] ?? ($intake['dob'] ?? 'N/A')) }} @if(!empty($demo['age']) || !empty($intake['age']))({{ $demo['age'] ?? $intake['age'] }} yrs)@elseif($consultation->age_range)({{ $consultation->age_range }})@endif</td>
        <td><span class="label">Dietary Preference</span>{{ ucfirst($consultation->dietary_preference ?: 'Standard') }}</td>
    </tr>
    <tr>
        <td><span class="label">Height / Weight</span>{{ $demo['height'] ?? ($intake['height'] ?? '-') }} &bull; {{ $demo['weight'] ?? ($intake['weight'] ?? '-') }} kg</td>
        <td><span class="label">Referred By</span>{{ $demo['referred_by'] ?? ($intake['referred_by'] ?? 'Self / Direct') }}</td>
        <td><span class="label">Submitted On</span>{{ $consultation->created_at?->format('d M Y, h:i A') }}</td>
    </tr>
    <tr>
        <td colspan="3"><span class="label">Residential Address</span>{{ $demo['address'] ?? ($intake['address'] ?? 'Not specified') }}</td>
    </tr>
</table>

<div class="section-title">2. Patient Health Goals &amp; Chief Concern</div>
@if(count($consultation->clinical_focus_areas) > 0)
    <div style="margin-bottom: 6px;">
        <span class="label">Focus Areas</span>
        @foreach($consultation->clinical_focus_areas as $area)
            <span class="badge">{{ $area }}</span>
        @endforeach
    </div>
@endif
<div class="box"><span class="label">What the patient hopes to achieve</span>{{ is_array($goalsData) ? ($goalsData['achieve'] ?? ($goalsData['hopes_to_achieve'] ?? ($consultation->patient_display_concern ?: 'No specific goals written.'))) : $goalsData }}</div>
<div class="box"><span class="label">Chief Health Complaint / Symptoms</span>{{ $consultation->patient_display_concern }}</div>

<div class="section-title">3. Current Situation (Chronological Health Problems)</div>
@if(is_array($problems) && count($problems) > 0)
    <table>
        <thead>
            <tr>
                <th style="width: 30px;">#</th>
                <th>Problem / Condition</th>
                <th>Duration / Since When</th>
                <th>Symptoms</th>
                <th>How It Began</th>
            </tr>
        </thead>
        <tbody>
            @foreach($problems as $idx => $prob)
                @if(is_array($prob))
                    <tr>
                        <td>{{ $idx + 1 }}</td>
                        <td>{{ $prob['problem'] ?? ($prob['title'] ?? '-') }}</td>
                        <td>{{ $prob['duration'] ?? '-' }}</td>
                        <td>{{ $prob['symptoms'] ?? '-' }}</td>
                        <td>{{ $prob['how_began'] ?? ($prob['how_it_began'] ?? '-') }}</td>
                    </tr>
                @elseif(!empty($prob))
                    <tr>
                        <td>{{ $idx + 1 }}</td>
                        <td colspan="4">{{ $prob }}</td>
                    </tr>
                @endif
            @endforeach
        </tbody>
    </table>
@else
    <div class="box">No chronological problems listed separately.</div>
@endif

<div class="section-title">4. Current Medications &amp; Supplements</div>
@if(is_array($meds) && count($meds) > 0)
    <table>
        <thead>
            <tr>
                <th>Medication / Supplement</th>
                <th>Condition</th>
                <th>Dosage</th>
                <th>Timing</th>
                <th>Duration</th>
                <th>Side Effects</th>
            </tr>
        </thead>
        <tbody>
            @foreach($meds as $med)
                @if(is_array($med) && (!empty($med['name']) || !empty($med['medication'])))
                    <tr>
                        <td>{{ $med['name'] ?? ($med['medication'] ?? '-') }}</td>
                        <td>{{ $med['for_what'] ?? ($med['reason'] ?? '-') }}</td>
                        <td>{{ $med['dosage'] ?? '-' }}</td>
                        <td>{{ $med['timing'] ?? ($med['time'] ?? '-') }}</td>
                        <td>{{ $med['duration'] ?? ($med['since'] ?? ($med['since_how_long'] ?? '-')) }}</td>
                        <td>{{ $med['problems'] ?? ($med['side_effects'] ?? 'None') }}</td>
                    </tr>
                @endif
            @endforeach
        </tbody>
    </table>
@else
    <div class="box">No regular medications or supplements specified.</div>
@endif
<div class="box"><span class="label">Other Therapies / Treatments</span>{{ $otherTherapy ?: ($history['other_therapies'] ?? 'None reported.') }}</div>

<div class="section-title">5. Past Medical History &amp; Lifestyle</div>
<table>
    <tr>
        <td style="width: 50%;"><span class="label">Major Past Problems / Surgeries</span>{{ $history['past_problems_surgeries'] ?? ($history['past_health_problems'] ?? ($history['surgeries'] ?? 'None reported')) }}</td>
        <td style="width: 50%;"><span class="label">Allergies / Food Aggravations</span>{{ $history['allergies_food_aggravations'] ?? ($history['allergies'] ?? 'None reported') }}</td>
    </tr>
    <tr>
        <td><span class="label">Emergency Treatments</span>{{ $history['emergency_treatments'] ?? 'None reported' }}</td>
        <td><span class="label">Past Hospitalizations</span>{{ $history['hospitalizations'] ?? ($history['past_hospitalization'] ?? 'None reported') }}</td>
    </tr>
    <tr>
        <td><span class="label">Regular Exercise</span>{{ $history['regular_exercise'] ?? ($history['exercise'] ?? 'None reported') }}</td>
        <td><span class="label">Sleep Pattern</span>Quality: {{ $history['sleep_quality'] ?? 'Normal' }} | Difficulty: {{ $history['sleep_difficulty'] ?? 'N/A' }} | Bedtime: {{ $history['sleep_bedtime'] ?? ($history['bedtime'] ?? 'N/A') }} | Wake: {{ $history['sleep_waketime'] ?? ($history['sleep_wake_time'] ?? ($history['wake_time'] ?? 'N/A')) }}</td>
    </tr>
    <tr>
        <td><span class="label">Stress &amp; Details</span>{{ $history['stress_details'] ?? ($history['major_stress'] ?? 'None reported') }}</td>
        <td><span class="label">Habits / Addictions</span>{{ $history['habits_addictions'] ?? ($history['habits'] ?? 'None reported') }}</td>
    </tr>
    <tr>
        <td colspan="2"><span class="label">Family Medical History</span>{{ $history['family_history'] ?? 'No significant family history noted.' }}</td>
    </tr>
</table>

<div class="section-title">6. Daily Meal Plan (24-Hour Diet Recall)</div>
<table>
    <tr>
        <td><span class="label">Wake Up</span>{{ $meals['wake_up'] ?? '-' }}</td>
        <td><span class="label">Breakfast</span>{{ $meals['breakfast'] ?? '-' }}</td>
        <td><span class="label">Mid-Morning Snack</span>{{ $meals['snack'] ?? ($meals['snack_morning'] ?? ($meals['mid_morning_snack'] ?? '-')) }}</td>
        <td><span class="label">Lunch</span>{{ $meals['lunch'] ?? '-' }}</td>
    </tr>
    <tr>
        <td><span class="label">Dinner</span>{{ $meals['dinner'] ?? '-' }}</td>
        <td><span class="label">Bedtime</span>{{ $meals['bedtime'] ?? '-' }}</td>
        <td colspan="2"><span class="label">Anything in Between</span>{{ $meals['anything_in_between'] ?? ($meals['in_between'] ?? '-') }}</td>
    </tr>
</table>

<div class="section-title">7. Uploaded Lab Reports</div>
@if(is_array($labFiles) && count($labFiles) > 0)
    <ul>
        @foreach($labFiles as $report)
            <li>{{ is_array($report) ? ($report['name'] ?? basename($report['file_path'] ?? 'Report')) : basename($report) }}</li>
        @endforeach
    </ul>
@else
    <div class="box">No lab report files uploaded by patient.</div>
@endif

@if($consultation->doctor_notes)
    <div class="section-title">8. Doctor Clinical Notes</div>
    <div class="box">{{ $consultation->doctor_notes }}</div>
@endif

<div class="footer">
    <strong>Legal / Medical Disclaimer:</strong> Doctors / Nutritionists shall not be held responsible for any consequences of receiving incomplete or inaccurate information.
</div>
</body>
</html>
