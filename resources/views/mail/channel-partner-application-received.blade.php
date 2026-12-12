{{-- Plain text email: values are not HTML-escaped, because a text part is never rendered as HTML. --}}
New channel partner application from the website.

Name: {!! $name !!}
Email: {!! $email !!}
Phone: {!! $phone ?: 'Not given' !!}
Country and preferred territory: {!! $territory !!}
Current occupation: {!! $occupation !!}
LinkedIn: {!! $linkedin ?: 'Not given' !!}
CV attached: {!! $files === [] ? 'No' : implode(', ', array_column($files, 'name')) !!}

Industries and professional networks:
{!! $networks !!}

Relevant commercial experience:
{!! $experience !!}

Brief introduction:
{!! $introduction !!}
