## Git Cheat Sheet

- Stop tracking a file
  `git update-index --assume-unchanged <file>`

- Remove file from index (add to .gitignore)
  `git rm --cached <file>`

- Remove folder recursively from index (add to .gitignore)
  `git rm -r --cached <folder>`

## Git Patch Workflow

- Create patch for last commit
  `git format-patch -1 HEAD`

- Create patch for last N commits
  `git format-patch -N`

- Create patch between two commits
  `git format-patch <start-commit>..<end-commit>`

- Create a combined patch (single file)
  `git format-patch -N --stdout > feature.patch`

- Apply patch (unstaged changes only)
  `git apply path/to/patch.patch`

- Apply patch with commit info (preserves author/message)
  `git am path/to/patch.patch`

- Undo `git apply`
  `git restore .` or `git reset --hard`

- Undo `git am`
  `git reset --hard HEAD~1`

## Todos

- Color scheme interface for ease change of color
