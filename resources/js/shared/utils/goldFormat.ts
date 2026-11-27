

const goldFormatter = new Intl.NumberFormat('en-US')

export function formatGold(amount: number) {
  return goldFormatter.format(amount)
}

export function formatGoldInText(text: string) {
  return text.replace(/(?<![\d.,])\d+(?=\s+gold\b)/gi, (amount) => formatGold(Number(amount)))
}
