"use client"

import * as React from "react"
import { Check, ChevronsUpDown, Plus, X } from "lucide-react"

import { Button } from "@/components/ui/button"
import { Input } from "@/components/ui/input"
import { Command, CommandEmpty, CommandGroup, CommandInput, CommandItem, CommandList, CommandSeparator } from "@/components/ui/command"
import { Popover, PopoverContent, PopoverTrigger } from "@/components/ui/popover"
import { cn } from "@/lib/utils"

export interface ComboOption {
  value: string
  label: string
}

interface ComboboxProps {
  value?: string
  onChange: (value: string) => void
  options: ComboOption[]
  placeholder?: string
  emptyMessage?: string
  className?: string
  disabled?: boolean
  /** When provided, shows a "create new" row that lets the user add an option on the fly. */
  onCreate?: (name: string) => Promise<ComboOption | void> | ComboOption | void
  createLabel?: string
}

export function Combobox({
  value,
  onChange,
  options,
  placeholder = "Pilih opsi",
  emptyMessage = "Tidak ditemukan",
  className,
  disabled = false,
  onCreate,
  createLabel = "Tambah baru",
}: ComboboxProps) {
  const [open, setOpen] = React.useState(false)
  const [search, setSearch] = React.useState("")
  const [creating, setCreating] = React.useState(false)
  const [saving, setSaving] = React.useState(false)
  const [newName, setNewName] = React.useState("")

  const selected = options.find((o) => o.value === value)

  const filteredOptions = React.useMemo(() => {
    const q = search.trim().toLowerCase()
    if (!q) return options
    return options.filter((o) => o.label.toLowerCase().includes(q))
  }, [options, search])

  const resetCreateState = () => {
    setCreating(false)
    setNewName("")
  }

  const handleOpenChange = (v: boolean) => {
    setOpen(v)
    if (!v) {
      setSearch("")
      resetCreateState()
    }
  }

  const handleCreate = async () => {
    const name = newName.trim()
    if (!name || !onCreate || saving) return
    setSaving(true)
    try {
      const created = await onCreate(name)
      if (created?.value) onChange(created.value)
      resetCreateState()
      setSearch("")
      setOpen(false)
    } finally {
      setSaving(false)
    }
  }

  return (
    <Popover open={open} onOpenChange={handleOpenChange}>
      <PopoverTrigger asChild>
        <Button
          variant="outline"
          role="combobox"
          aria-expanded={open}
          className={cn("w-full justify-between font-normal", className)}
          disabled={disabled}
        >
          <span className={cn("truncate", !selected && "text-muted-foreground")}>{selected ? selected.label : placeholder}</span>
          <ChevronsUpDown className="ml-2 h-4 w-4 shrink-0 opacity-50" />
        </Button>
      </PopoverTrigger>
      <PopoverContent className="w-[--radix-popover-trigger-width] p-0" align="start" portal={false}>
        <Command shouldFilter={false}>
          {!creating && <CommandInput placeholder="Cari..." value={search} onValueChange={setSearch} />}
          <CommandList>
            {creating ? (
              <div className="flex items-center gap-2 p-2">
                <Input
                  autoFocus
                  value={newName}
                  onChange={(e) => setNewName(e.target.value)}
                  onKeyDown={(e) => {
                    if (e.key === "Enter") { e.preventDefault(); handleCreate() }
                    if (e.key === "Escape") { e.preventDefault(); resetCreateState() }
                  }}
                  placeholder="Nama baru..."
                  className="h-9"
                />
                <Button
                  type="button"
                  size="icon"
                  className="h-9 w-9 shrink-0"
                  onClick={handleCreate}
                  disabled={saving || !newName.trim()}
                >
                  <Check className="h-4 w-4" />
                </Button>
                <Button
                  type="button"
                  variant="ghost"
                  size="icon"
                  className="h-9 w-9 shrink-0"
                  onClick={resetCreateState}
                >
                  <X className="h-4 w-4" />
                </Button>
              </div>
            ) : (
              <>
                {filteredOptions.length === 0 && <CommandEmpty>{emptyMessage}</CommandEmpty>}
                <CommandGroup>
                  {filteredOptions.map((option) => (
                    <CommandItem
                      key={option.value}
                      value={option.value}
                      onSelect={() => {
                        onChange(option.value)
                        setOpen(false)
                      }}
                    >
                      <Check className={cn("mr-2 h-4 w-4", option.value === value ? "opacity-100" : "opacity-0")} />
                      {option.label}
                    </CommandItem>
                  ))}
                </CommandGroup>
                {onCreate && (
                  <>
                    <CommandSeparator />
                    <CommandGroup>
                      <CommandItem
                        value="__create_new_option__"
                        onSelect={() => { setNewName(search); setCreating(true) }}
                        className="text-primary font-medium"
                      >
                        <Plus className="mr-2 h-4 w-4" />
                        {search.trim() ? `${createLabel}: "${search.trim()}"` : createLabel}
                      </CommandItem>
                    </CommandGroup>
                  </>
                )}
              </>
            )}
          </CommandList>
        </Command>
      </PopoverContent>
    </Popover>
  )
}

export default Combobox
