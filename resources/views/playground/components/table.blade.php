@php
    // Sample data.
    $people = new \Illuminate\Pagination\LengthAwarePaginator([
        ['name' => 'Ana Putri', 'email' => 'ana@example.com', 'status' => 'ACTIVE'],
        ['name' => 'Budi Santoso', 'email' => 'budi@example.com', 'status' => 'ACTIVE'],
        ['name' => 'Citra Lestari', 'email' => 'citra@example.com', 'status' => 'PENDING'],
    ], 3, 15);
@endphp
{!! (new class($people) extends \Laravolt\Suitable\TableView {
    protected function columns()
    {
        return [
            \Laravolt\Suitable\Columns\Numbering::make('No'),
            \Laravolt\Suitable\Columns\Text::make('name', 'Name'),
            \Laravolt\Suitable\Columns\Text::make('email', 'Email'),
            \Laravolt\Suitable\Columns\Label::make('status', 'Status'),
        ];
    }
})->title('Tabel')->render() !!}
