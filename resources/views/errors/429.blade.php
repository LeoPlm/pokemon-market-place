@include('errors.page', [
    'code' => 429,
    'title' => 'Trop de demandes',
    'message' => 'Vous avez fait trop de demandes en peu de temps. Patientez une minute avant de réessayer.',
])
