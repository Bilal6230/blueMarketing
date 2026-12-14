                                        @foreach ($data as $i)
                                            <tr>
                                                <td>{{ $i->id }}</td>
                                                <td>
                                                    <a href="{{ route('lead.work', ['id' => $i->id, 'status' => true]) }}">
                                                        {{ $i->first_name }} {{ $i->last_name }}
                                                    </a>
                                                </td>
                                                <td><i class="fa fa-phone"></i><a href="tel:{{ $i->phone_number }}">
                                                        {{ $i->phone_number }}</a> </td>
                                                <td><span
                                                        class="badge {{ Setting::getColorClass($i->follow_status) }}">{{ Setting::getCallStatus($i->follow_status) }}</span>
                                                </td>
                                                <td>
                                                    @php
                                                        $projectId = is_array($i->project_id) ? null : $i->project_id;

                                                        $projectClass = Setting::getProjectColorClass($projectId);
                                                        $projectClass = is_array($projectClass)
                                                            ? implode(' ', array_filter($projectClass))
                                                            : (string) ($projectClass ?? '');

                                                        $projectName = $i->project_name ?? optional($i->project)->project ?? 'No Project';
                                                        $projectName = is_array($projectName)
                                                            ? implode(', ', array_filter($projectName))
                                                            : (string) ($projectName ?? 'No Project');

                                                        if (trim($projectName) === '') {
                                                            $projectName = 'No Project';
                                                        }
                                                    @endphp
                                                    <span class="btn btn-sm {{ $projectClass }}">
                                                        {{ $projectName }}
                                                    </span>
                                                </td>
                                                <td>
                                                    @if ($i->users->isEmpty())<span class="text-muted">Unassigned</span>@endif
                                                    @foreach ($i->users as $u)
                                                        <button
                                                            class="btn btn-sm btn-primary ">{{ $u->name }}</button>
                                                    @endforeach
                                                </td>
                                                <td>{{ $i->business }}</td>
                                                <td>{{ Setting::getformatedDate($i->follow_up) }}</td>
                                                @canany(['update lead', 'delete lead'])
                                                    <td class="blue-actions-cell">
                                                        <div class="btn-group">
                                                            @if(auth()->user()->can('update lead') && \App\Support\Crm\LeadRecordAccess::allows(auth()->user(),$i,'update'))
                                                                <button class="btn btn-sm btn-primary btn-edit"
                                                                    data-id="{{ $i->id }}"><i
                                                                        class="fas fa-pencil-alt"></i></button>
                                                            @endif
                                                            @if(auth()->user()->can('delete lead') && \App\Support\Crm\LeadRecordAccess::allows(auth()->user(),$i,'delete'))
                                                                <button class="btn btn-sm btn-danger btn-delete" title="Request discontinue"
                                                                    data-id="{{ $i->id }}"
                                                                    data-name="{{ $i->first_name }} {{ $i->last_name }}"><i
                                                                        class="fas fa-ban"></i></button>
                                                            @endif
                                                        </div>
                                                    </td>
                                                @endcanany
                                            </tr>
                                        @endforeach
