'use strict';

const fs = require('fs');
const path = require('path');

const DEFAULT_SETTINGS = {
  lanAccessEnabled: false,
  lanAllowAdmin: true,
  lanHttpPort: 8089,
  autoCheckUpdates: true
};

class SettingsService {
  constructor(paths) {
    this.paths = paths;
    this.filePath = path.join(paths.configDir, 'desktop-settings.json');
    this.settings = { ...DEFAULT_SETTINGS };
    this.load();
  }

  load() {
    try {
      if (fs.existsSync(this.filePath)) {
        const parsed = JSON.parse(fs.readFileSync(this.filePath, 'utf8'));
        this.settings = { ...DEFAULT_SETTINGS, ...parsed };
      } else {
        this.save();
      }
    } catch {
      this.settings = { ...DEFAULT_SETTINGS };
    }
    return this.settings;
  }

  save() {
    fs.mkdirSync(path.dirname(this.filePath), { recursive: true });
    fs.writeFileSync(this.filePath, JSON.stringify(this.settings, null, 2), 'utf8');
    return this.settings;
  }

  get(key) {
    return key ? this.settings[key] : { ...this.settings };
  }

  update(partial) {
    this.settings = { ...this.settings, ...partial };
    return this.save();
  }
}

module.exports = SettingsService;
