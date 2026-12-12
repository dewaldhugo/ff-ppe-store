{{-- Plain text email: values are not HTML-escaped, because a text part is never rendered as HTML. --}}
New speculative application from the website.

Name: {!! $name !!}
Email: {!! $email !!}
Phone: {!! $phone ?: 'Not given' !!}
Attached: {!! $files === [] ? 'Nothing' : implode(', ', array_column($files, 'name')) !!}

{!! $details !!}
