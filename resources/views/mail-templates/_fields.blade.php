<details class="card" style="margin-top:1rem">
    <summary><strong>Pola do wstawienia</strong></summary>
    <dl class="details" style="margin-top:.75rem">
        @foreach (\App\Hub\MailTemplates::FIELDS as $field => $description)
            <dt><code>{{ '{'.$field.'}' }}</code></dt><dd>{{ $description }}</dd>
        @endforeach
    </dl>
</details>
