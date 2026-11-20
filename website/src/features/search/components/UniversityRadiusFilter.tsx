'use client';

import { useId, useState } from 'react';

type University = { id: number; name: string };

export function UniversityRadiusFilter({
  universities,
  selectedUniversity,
  distance,
  labels,
}: {
  universities: University[];
  selectedUniversity: string;
  distance: string;
  labels: { university: string; distance: string; any: string; required: string };
}) {
  const [universityId, setUniversityId] = useState(selectedUniversity);
  const [radius, setRadius] = useState(distance || '5');
  const universityFieldId = useId();
  const radiusFieldId = useId();
  const hintId = useId();

  return (
    <>
      <label className="text-xs font-medium text-slate-600" htmlFor={universityFieldId}>
        {labels.university}
        <select
          id={universityFieldId}
          name="university_id"
          value={universityId}
          onChange={(event) => setUniversityId(event.target.value)}
          className="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-slate-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700"
        >
          <option value="">{labels.any}</option>
          {universities.map((university) => (
            <option key={university.id} value={university.id}>
              {university.name}
            </option>
          ))}
        </select>
      </label>
      <label className="text-xs font-medium text-slate-600" htmlFor={radiusFieldId}>
        {labels.distance}
        <input
          id={radiusFieldId}
          name="max_distance_km"
          type="number"
          min="0.1"
          max="500"
          step="0.1"
          inputMode="decimal"
          value={universityId ? radius : ''}
          disabled={!universityId}
          required={Boolean(universityId)}
          onChange={(event) => setRadius(event.target.value)}
          aria-describedby={hintId}
          className="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm enabled:bg-white enabled:text-slate-900 disabled:bg-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700"
        />
        <span id={hintId} className="mt-1 block text-xs font-normal text-slate-500">
          {labels.required}
        </span>
      </label>
    </>
  );
}
