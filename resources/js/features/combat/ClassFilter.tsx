import type { ClassCode } from './combatProfile'
import { fieldClass } from '../../shared/components/guildUi'

export function ClassFilter({
  value,
  onChange,
}: {
  value: ClassCode | 'all'
  onChange: (value: ClassCode | 'all') => void
}) {
  return (
    <label className="flex items-center gap-2">
      <span className="text-sm font-semibold">Class</span>
      <select
        className={fieldClass}
        value={value}
        onChange={(event) => onChange(event.target.value as ClassCode | 'all')}
      >
        <option value="all">All Classes</option>
        <option value="warrior">Warrior</option>
        <option value="ranger">Ranger</option>
        <option value="mage">Mage</option>
        <option value="cleric">Cleric</option>
      </select>
    </label>
  )
}
