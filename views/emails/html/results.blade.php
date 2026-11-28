<x-mail::html.notification>
    <x-slot:body>
        {!! $formatter->convert($blueprint->place
            ? $translator->trans('ernestdefoe-rosette.email.results.placed_body', ['{place}' => \ErnestDefoe\Rosette\Notification\ResultsBlueprint::place($translator, $blueprint->place), '{title}' => $blueprint->discussion->title, '{url}' => $url->to('forum')->route('rosette.contest', ['id' => $blueprint->contestId])])
            : $translator->trans('ernestdefoe-rosette.email.results.body', ['{title}' => $blueprint->discussion->title, '{url}' => $url->to('forum')->route('rosette.contest', ['id' => $blueprint->contestId])])) !!}
    </x-slot:body>
</x-mail::html.notification>
