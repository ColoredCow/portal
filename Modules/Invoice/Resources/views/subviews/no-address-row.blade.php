<tr>
    <td>{{ $index }}</td>
    <td>{{ $name }}</td>
    <td colspan="6">
        {{ __('No address with a country. We need it for the currency and the tax.') }}
        @can('update', $client)
            <a href="{{ route('client.edit', [$client, 'address']) }}">{{ __('Add an address') }}</a>
        @endcan
    </td>
</tr>
